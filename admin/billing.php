<?php
require_once __DIR__ . '/includes/auth.php';
require_role(['admin','staff']);
$page_title='Billing'; $order=null; $items=[];

// Multi-store context: a restricted staff login always bills against their
// own store. An unrestricted admin can switch which store this POS
// terminal is selling for (remembered in session across add/remove/
// checkout requests) via ?set_store=ID. Every bill gets tagged with this
// store so per-store products deduct the right store's stock, and so
// Reports/Dashboard can break sales down by store later.
$allStores = $pdo->query("SELECT id, name FROM dark_stores WHERE is_active = 1 ORDER BY name")->fetchAll();
if (isset($_GET['set_store']) && session_store_id() === null) {
    $_SESSION['billing_store_id'] = (int)$_GET['set_store'] ?: null;
    header('Location: billing.php');
    exit;
}
$posStoreId = session_store_id();
if ($posStoreId === null) {
    $posStoreId = $_SESSION['billing_store_id'] ?? (isset($allStores[0]) ? (int)$allStores[0]['id'] : null);
}

function bill_icon($name){$n=strtolower($name);if(strpos($n,'tomato')!==false)return '🍅';if(strpos($n,'potato')!==false)return '🥔';if(strpos($n,'onion')!==false)return '🧅';if(strpos($n,'carrot')!==false)return '🥕';if(strpos($n,'cucumber')!==false)return '🥒';if(strpos($n,'capsicum')!==false)return '🫑';return '🥬';}
if(isset($_GET['receipt'])){ $rid=(int)$_GET['receipt'];$st=$pdo->prepare("SELECT * FROM orders WHERE id=?");$st->execute([$rid]);$ro=$st->fetch();if(!$ro)exit('Receipt not found.');$it=$pdo->prepare("SELECT * FROM order_items WHERE order_id=?");$it->execute([$rid]);$ri=$it->fetchAll();$sub=array_sum(array_column($ri,'subtotal'));$discount=(float)$ro['discount_amount'];?><!doctype html><html><head><meta charset="utf-8"><title>Receipt #<?=$rid?></title><link rel="stylesheet" href="../assets/css/style.css"><link rel="stylesheet" href="admin.css"><style>@media print{.no-print{display:none!important}}body{padding:30px;background:#f7f9f8}.receipt{max-width:620px;margin:auto;background:#fff;padding:28px;border:1px solid #e3e9e5;border-radius:14px}.receipt-header{display:flex;align-items:center;gap:14px;padding-bottom:12px;margin-bottom:8px;border-bottom:1px solid #edf0ee}.receipt-logo{width:74px;height:74px;object-fit:contain;border-radius:12px;background:#f3f8f4;padding:10px}.receipt-brand h2{margin:0;font-size:28px;line-height:1.1;color:#183329}.receipt-brand small{display:block;color:#5d6963;margin-top:4px}.receipt table{width:100%;border-collapse:collapse}.receipt th,.receipt td{padding:10px;border-bottom:1px solid #edf0ee;text-align:left}.receipt-summary{margin-top:8px}.receipt-summary p{margin:4px 0}.receipt-meta{margin:14px 0 10px;color:#42524d}.receipt-meta strong{display:block;color:#17231f}.receipt-total{font-size:18px;color:#103328}</style></head><body><div class="receipt"><div class="receipt-header"><img class="receipt-logo" src="../assets/images/logo-icon.png" alt="<?=h(SITE_NAME)?> logo"><div class="receipt-brand"><h2><?=h(SITE_NAME)?></h2><small>Fresh groceries &amp; daily delivery</small></div></div><div class="receipt-meta"><strong>Bill #<?=$rid?></strong><span><?=h(format_ist($ro['created_at']))?></span></div><p><?=h($ro['customer_name'])?><br><?=h($ro['phone'])?></p><table><tr><th>Item</th><th>Qty</th><th>Total</th></tr><?php foreach($ri as $r):?><tr><td><?=h($r['name'])?></td><td><?=$r['quantity']?></td><td>₹<?=number_format($r['subtotal'],2)?></td></tr><?php endforeach;?></table><div class="receipt-summary"><p>Subtotal: ₹<?=number_format($sub,2)?></p><p>Discount (<?=number_format($sub>0?$discount/$sub*100:0,2)?>%): -₹<?=number_format($discount,2)?></p><p class="receipt-total"><strong>Total: ₹<?=number_format($ro['total_amount'],2)?></strong></p></div><button class="admin-btn admin-btn-primary no-print" onclick="window.print()">Print Receipt</button> <a class="admin-btn no-print" href="billing.php">New Bill</a></div></body></html><?php exit; }
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['checkout'])){
    require_csrf();
    $name=trim($_POST['customer_name']??'Walk-in Customer');
    $email=trim($_POST['email']??'walkin@local');
    $phone=trim($_POST['phone']??'0000000000');
    $address=trim($_POST['address']??'Store counter');
    $discountPct=max(0,min(100,(float)($_POST['discount_percent']??0)));
    $payment=in_array($_POST['payment_method']??'', ['cash','upi_qr'], true)?$_POST['payment_method']:'cash';
    $cart=$_SESSION['billing_cart']??[];

    if(!$cart){
        $_SESSION['flash']=['type'=>'error','message'=>'Add at least one item.'];
    } else {
        try {
            $pdo->beginTransaction();
            $subtotal=0;
            $linesToSave=[];

            foreach($cart as $entry){
                if(!is_array($entry)) continue;

                $vegId=(int)($entry['id'] ?? 0);
                $qty=(float)($entry['qty'] ?? 0);
                if($vegId <= 0 || $qty <= 0) continue;

                $productStmt=$pdo->prepare("SELECT id,name,unit,stock,cost_price,price,sale_price FROM vegetables WHERE id=? FOR UPDATE");
                $productStmt->execute([$vegId]);
                $product=$productStmt->fetch();
                if(!$product) throw new Exception('Invalid product.');

                $variantId = isset($entry['variant_id']) && $entry['variant_id'] !== null ? (int)$entry['variant_id'] : null;
                $variantLabel = null;
                $baseQty = $qty;
                $productUnit = strtolower(trim((string)($product['unit'] ?? 'kg')));
                $isWeightUnit = strpos($productUnit, 'kg') !== false || strpos($productUnit, 'gram') !== false || strpos($productUnit, 'litre') !== false || strpos($productUnit, 'liter') !== false || $productUnit === 'g' || $productUnit === 'ml';

                if($variantId){
                    $variantStmt=$pdo->prepare("SELECT id,label,price FROM vegetable_variants WHERE id=? AND vegetable_id=?");
                    $variantStmt->execute([$variantId,$vegId]);
                    $variant=$variantStmt->fetch();
                    if($variant){
                        $variantLabel = (string)($variant['label'] ?? '');
                        $fraction = size_fraction_of_base_unit($variantLabel, $product['unit']);
                        if($fraction !== null && $fraction > 0){
                            $baseQty = round($qty * $fraction, 4);
                        }
                    }
                } elseif($isWeightUnit) {
                    // Non-variant weight/volume sale: qty is grams (or ml) entered
                    // via the Sale Mode toggle (weight or price-derived), not a
                    // count of the product's base unit. Convert to the product's
                    // stock unit (kg/litre) before comparing against stock.
                    $baseQty = round($qty / 1000, 4);
                } else {
                    $unitLabel = trim((string)($entry['unit'] ?? $product['unit']));
                    if($unitLabel !== '' && $unitLabel !== $productUnit){
                        $fraction = size_fraction_of_base_unit($unitLabel, $product['unit']);
                        if($fraction !== null && $fraction > 0){
                            $baseQty = round($qty * $fraction, 4);
                        }
                    }
                }

                if(get_effective_stock($pdo, $vegId, $posStoreId) < (float)$baseQty) {
                    throw new Exception('Insufficient stock for '.($entry['name'] ?? $product['name']).'.');
                }

                $unitPrice=(float)($entry['price'] ?? get_effective_price($product));
                $kgEquivalent = $baseQty;
                $lineTotal=round($unitPrice * max($kgEquivalent, 0.0001), 2);
                $subtotal += $lineTotal;
                $linesToSave[] = [
                    'veg_id' => $vegId,
                    'variant_id' => $variantId,
                    'variant_label' => $variantLabel ?: null,
                    'name' => $entry['name'] ?? $product['name'],
                    'qty' => $qty,
                    'base_qty' => $baseQty,
                    'unit_price' => $unitPrice,
                    'line_total' => $lineTotal,
                    'before_stock' => (float)$product['stock'],
                    'cost_price' => (float)($product['cost_price'] ?? 0),
                ];
            }

            if(!$linesToSave) throw new Exception('Add at least one item.');

            $discount=round($subtotal*$discountPct/100,2);
            $total=round($subtotal-$discount,2);

            // source='pos' keeps this walk-in counter sale out of the online
            // delivery lifecycle tabs in admin/orders.php (no rider/dispatch
            // needed) — it gets its own dedicated "POS Bills" tab instead.
            $st=$pdo->prepare("INSERT INTO orders (customer_name,email,phone,address,total_amount,payment_method,payment_status,order_status,discount_amount,source,dark_store_id) VALUES (?,?,?,?,?,?, 'paid','placed',?,'pos',?)");
            $st->execute([$name,$email,$phone,$address,$total,$payment,$discount,$posStoreId]);
            $oid=$pdo->lastInsertId();

            $hasVariantCols=false;
            try {
                $c=$pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'order_items' AND COLUMN_NAME = 'vegetable_variant_id'");
                $c->execute([(string)$pdo->query('SELECT DATABASE()')->fetchColumn()]);
                $hasVariantCols=$c->fetchColumn()>0;
            } catch (PDOException $e) {
                $hasVariantCols=false;
            }

            if($hasVariantCols){
                $it=$pdo->prepare("INSERT INTO order_items (order_id,vegetable_id,vegetable_variant_id,variant_label,name,price,quantity,subtotal,cost_price) VALUES (?,?,?,?,?,?,?,?,?)");
            } else {
                $it=$pdo->prepare("INSERT INTO order_items (order_id,vegetable_id,name,price,quantity,subtotal,cost_price) VALUES (?,?,?,?,?,?,?)");
            }

            foreach($linesToSave as $line){
                if($hasVariantCols){
                    $it->execute([$oid,$line['veg_id'],$line['variant_id'],$line['variant_label'],$line['name'],$line['unit_price'],$line['qty'],$line['line_total'],$line['cost_price']]);
                } else {
                    $it->execute([$oid,$line['veg_id'],$line['name'],$line['unit_price'],$line['qty'],$line['line_total'],$line['cost_price']]);
                }
            }

            $mv=$pdo->prepare("INSERT INTO inventory_movements (vegetable_id,movement_type,quantity,reference_id,notes,created_by) VALUES (?,'sale',?,?,?,?)");

            foreach($linesToSave as $line){
                // apply_stock_delta routes to the right pool for this
                // product (store_inventory for per_store products, the
                // shared vegetables.stock column otherwise) and atomically
                // rejects the change if stock isn't actually enough —
                // catching the case where another sale beat us to it.
                if (!apply_stock_delta($pdo, $line['veg_id'], -(float)$line['base_qty'], $posStoreId)) {
                    throw new Exception('Stock changed during checkout. Please retry.');
                }

                $mv->execute([$line['veg_id'], -(float)$line['base_qty'], $oid, 'Billing sale', $_SESSION['admin_id']]);
            }

            $pdo->commit();
            unset($_SESSION['billing_cart']);
            $order=$oid;
            $_SESSION['flash']=['type'=>'success','message'=>"Bill #$oid created."];
        } catch (Throwable $e) {
            if($pdo->inTransaction()) $pdo->rollBack();
            $_SESSION['flash']=['type'=>'error','message'=>'Checkout failed: '.$e->getMessage()];
        }
    }
}
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['add_item'])){require_csrf();$id=(int)$_POST['vegetable_id'];$variantId=(int)($_POST['variant_id']??0);$saleMode=strtolower(trim($_POST['sale_mode'] ?? 'weight'));$saleValue=(float)($_POST['sale_value'] ?? $_POST['quantity'] ?? 1);$st=$pdo->prepare("SELECT * FROM vegetables WHERE id=?");$st->execute([$id]);$v=$st->fetch();$variant=null;if($variantId){try{$vStmt=$pdo->prepare("SELECT * FROM vegetable_variants WHERE id=? AND vegetable_id=?");$vStmt->execute([$variantId,$id]);$variant=$vStmt->fetch();}catch(PDOException $e){$variant=null;}}if($v){
    if($variant){
        // Preset pack size selected (e.g. "250 g" @ fixed price): sale_value is
        // simply how many packs, the weight/price toggle doesn't apply here.
        $q = max(1, round($saleValue <= 0 ? 1 : $saleValue));
    } else {
        $effectivePricePerKg=(float)get_effective_price($v);
        if($saleMode === 'price'){
            $totalGrams = $effectivePricePerKg > 0 ? (($saleValue / $effectivePricePerKg) * 1000) : 0;
        } else {
            $totalGrams = $saleValue;
        }
        $q = round(max(0, $totalGrams), 2);
    }

    // compute max allowed packs if variant
    $effStock = get_effective_stock($pdo, $v['id'], $posStoreId);
    $maxAllow = $effStock;
    if($variant){
        $frac = size_fraction_of_base_unit($variant['label'],$v['unit']);
        if($frac!==null && $frac>0){
            $maxAllow = (float)floor($effStock / $frac);
        }
    }
    if($maxAllow < 0.01){ $_SESSION['flash']=['type'=>'error','message'=>'Insufficient stock.']; header('Location: billing.php'); exit; }

    $isWeightUnit = stripos((string)$v['unit'], 'kg') !== false || stripos((string)$v['unit'], 'gram') !== false || stripos((string)$v['unit'], 'litre') !== false || stripos((string)$v['unit'], 'liter') !== false;
    $stockLimit = ($variant) ? $maxAllow : (($isWeightUnit) ? $maxAllow * 1000 : $maxAllow);
    if($q > $stockLimit) $q = $stockLimit;

    if(!isset($_SESSION['billing_cart'])) $_SESSION['billing_cart']=[];
    $key = $variant ? $id.'-'.$variant['id'] : (string)$id;
    if(isset($_SESSION['billing_cart'][$key])){ $_SESSION['billing_cart'][$key]['qty'] += $q; }
    else{ $_SESSION['billing_cart'][$key] = ['key'=>$key,'id'=>$v['id'],'variant_id'=>$variant['id']??null,'name'=>$variant ? $v['name'].' ('.$variant['label'].')' : $v['name'],'price'=>$variant ? (float)$variant['price'] : get_effective_price($v),'unit'=>$variant ? $variant['label'] : $v['unit'],'qty'=>$q,'sale_mode'=>$variant ? 'pack' : $saleMode]; }
    if((float)$_SESSION['billing_cart'][$key]['qty'] > $stockLimit) $_SESSION['billing_cart'][$key]['qty'] = $stockLimit;
}else $_SESSION['flash']=['type'=>'error','message'=>'Invalid product or insufficient stock.'];header('Location: billing.php');exit;}
if(isset($_GET['clear'])){unset($_SESSION['billing_cart']);header('Location: billing.php');exit;}
if(isset($_GET['remove'])){
    $removeKey=(string)$_GET['remove'];
    if(isset($_SESSION['billing_cart'][$removeKey])) unset($_SESSION['billing_cart'][$removeKey]);
    header('Location: billing.php');
    exit;
}
$q=$pdo->prepare("SELECT v.id,v.name,v.image_path,v.category,v.unit,v.price,v.sale_price,
        CASE WHEN v.stock_mode='per_store' THEN COALESCE(si.stock,0) ELSE v.stock END AS stock
    FROM vegetables v
    LEFT JOIN store_inventory si ON si.vegetable_id = v.id AND si.dark_store_id = ?
    WHERE v.is_active=1
    HAVING stock>0
    ORDER BY v.name");
$q->execute([$posStoreId]);
$products=$q->fetchAll();$productVariantsRaw = get_variants_by_vegetable($pdo, array_column($products,'id'));// Deduplicate variants by label (keep lowest price for repeated labels)
$billingCategoryCounts = [];
foreach ($products as $product) {
    $category = trim((string)($product['category'] ?? '')) ?: 'Uncategorized';
    $billingCategoryCounts[$category] = ($billingCategoryCounts[$category] ?? 0) + 1;
}
uksort($billingCategoryCounts, 'strnatcasecmp');
$productVariants = [];
foreach ($productVariantsRaw as $vid => $variantsList) {
    $map = [];
    foreach ($variantsList as $vv) {
        $label = trim($vv['label']);
        if ($label === '') continue;
        if (!isset($map[$label]) || (float)$vv['price'] < (float)$map[$label]['price']) {
            $map[$label] = $vv;
        }
    }
    $productVariants[$vid] = array_values($map);
}
$cart=$_SESSION['billing_cart']??[];$lines=[];$subtotal=0;if($cart){$qItem=$pdo->prepare("SELECT id,name,unit,price,sale_price,stock,cost_price FROM vegetables WHERE id=?");foreach($cart as $key=>$entry){if(is_array($entry)){ $vId=(int)$entry['id']; $qty=(float)($entry['qty'] ?? 0); $unit=$entry['unit'] ?? ''; $hasVariant=!empty($entry['variant_id']); $qItem->execute([$vId]); if($vRow=$qItem->fetch()){ $price=(float)$entry['price']; if($hasVariant){ $kgEquivalent=$qty; } else { $unitName=strtolower((string)($vRow['unit'] ?? 'kg')); $isWeightUnit=(strpos($unitName,'kg')!==false||strpos($unitName,'gram')!==false||strpos($unitName,'litre')!==false||strpos($unitName,'liter')!==false); $kgEquivalent=$isWeightUnit ? $qty/1000 : $qty; } $line=$price*max($kgEquivalent,0); $subtotal+=$line; $lines[]=['key'=>(string)$key,'v'=>$vRow,'qty'=>$qty,'price'=>$price,'line'=>$line,'unit'=>$unit,'variant_id'=>$entry['variant_id']??null]; } } else { $id=(int)$key; $qty=(float)$entry; $qItem->execute([$id]); if($vRow=$qItem->fetch()){ $price=($vRow['sale_price']!==null&&$vRow['sale_price']<$vRow['price'])?$vRow['sale_price']:$vRow['price']; $unitName=strtolower((string)($vRow['unit'] ?? 'kg')); $isWeightUnit=(strpos($unitName,'kg')!==false||strpos($unitName,'gram')!==false||strpos($unitName,'litre')!==false||strpos($unitName,'liter')!==false); $kgEquivalent=$isWeightUnit ? $qty/1000 : $qty; $line=$price*max($kgEquivalent,0); $subtotal+=$line; $lines[]=['key'=>(string)$key,'v'=>$vRow,'qty'=>$qty,'price'=>$price,'line'=>$line]; } } } }$flash=$_SESSION['flash']??null;unset($_SESSION['flash']);include __DIR__.'/includes/admin_header.php';
?>
<div class="admin-page-heading"><div><h1>Billing (POS)</h1><p>Create bills and manage customer purchases.</p></div><a class="admin-btn" href="billing.php?clear=1">Clear Cart</a></div>
<?php if($flash):?><div class="admin-alert admin-alert-<?=h($flash['type'])?>"><?=h($flash['message'])?><?php if($order):?> <a href="billing.php?receipt=<?=$order?>">Print receipt</a><?php endif;?></div><?php endif;?>
<?php if(!is_store_restricted() && count($allStores) > 1): ?>
<div class="admin-panel" style="margin-bottom:12px;display:flex;align-items:center;gap:10px;padding:10px 14px"><label style="font-weight:700;font-size:13px">Billing for store:</label><select onchange="window.location.href='billing.php?set_store='+this.value" style="height:32px;border:1px solid #d8e1dc;border-radius:7px;padding:0 8px"><?php foreach($allStores as $s): ?><option value="<?=$s['id']?>" <?=((int)$s['id']===(int)$posStoreId)?'selected':''?>><?=h($s['name'])?></option><?php endforeach; ?></select></div>
<?php elseif(is_store_restricted()): ?>
<div class="admin-panel" style="margin-bottom:12px;padding:10px 14px;font-size:13px;font-weight:700">Billing for store: <?php $curS=array_values(array_filter($allStores,fn($s)=>(int)$s['id']===(int)$posStoreId)); echo h($curS[0]['name'] ?? 'Your store'); ?></div>
<?php endif; ?>
<div class="billing-grid">
<section class="admin-panel">
<div class="admin-panel-head"><h2>Select Products</h2></div>
<div class="billing-product-filters">
<label class="billing-filter-control" for="billSearch"><span>Search products</span><input id="billSearch" type="search" placeholder="Search product names..."></label>
<label class="billing-filter-control" for="billCategory"><span>Category</span><select id="billCategory"><option value="">All categories</option><?php foreach($billingCategoryCounts as $category => $count): ?><option value="<?=h($category)?>"><?=h($category)?> (<?=$count?>)</option><?php endforeach; ?></select></label>
</div>
<div class="billing-product-list">
<?php foreach($products as $v):
    $price=($v['sale_price']!==null&&$v['sale_price']<$v['price'])?$v['sale_price']:$v['price'];
    $category=trim((string)($v['category'] ?? '')) ?: 'Uncategorized';
?>
<div class="billing-row" data-name="<?=h(strtolower($v['name']))?>" data-category="<?=h($category)?>">
<div class="billing-thumb"><?=veg_thumb_html($v)?></div>
<div><div class="billing-name"><?=h($v['name'])?></div><div class="billing-meta">₹<?=number_format($price,2)?> / <?=h($v['unit'])?> · <?=$v['stock']?> available</div></div>
<form method="post" style="display:flex;gap:5px;align-items:center;flex-wrap:wrap">
<input type="hidden" name="csrf_token" value="<?=h(csrf_token())?>">
<input type="hidden" name="vegetable_id" value="<?=$v['id']?>">
<?php if(!empty($productVariants[$v['id']])): ?><select name="variant_id" class="variant-select" style="height:31px;border:1px solid #d8e1dc;border-radius:7px;padding:0 5px;margin-right:5px"><option value="">— No pack (custom weight) —</option><?php foreach($productVariants[$v['id']] as $vv): ?><option value="<?=$vv['id']?>"><?=h($vv['label'])?> — ₹<?=number_format($vv['price'],2)?></option><?php endforeach; ?></select><?php endif; ?>
<select name="sale_mode" class="sale-mode" data-price-per-kg="<?=h((string)$price)?>" style="height:31px;border:1px solid #d8e1dc;border-radius:7px;padding:0 5px"><option value="weight">Weight (g)</option><option value="price">Price (₹)</option></select>
<input type="number" name="sale_value" class="sale-value" min="0" step="0.01" value="250" style="width:72px;height:31px;border:1px solid #d8e1dc;border-radius:7px;padding:0 5px">
<button class="billing-add" name="add_item" value="1">＋</button>
</form>
</div>
<?php endforeach; ?>
<div id="billingNoProducts" class="billing-no-products" hidden>No products match these filters.</div>
</div>
</section>
<section class="admin-panel"><div class="admin-panel-head"><h2>Current Bill</h2><span style="font-size:11px;color:#df2e24;font-weight:700"><?=count($lines)?> item(s)</span></div><div class="billing-cart">
<?php if($lines):?>
<div class="billing-cart-items">
<table class="billing-cart-table">
<thead><tr><th>Product</th><th>Qty</th><th>Price</th><th>Total</th><th></th></tr></thead>
<tbody>
<?php foreach($lines as $x):?>
<tr>
<td><div class="billing-cart-product"><span class="billing-cart-thumb"><?=cart_item_image_html($pdo, $x['v'])?></span><span><?=h($x['v']['name'])?></span></div></td>
<td><?=$x['qty']?> <?=h($x['unit'] ?? $x['v']['unit'])?></td>
<td>₹<?=number_format($x['price'],2)?></td>
<td>₹<?=number_format($x['line'],2)?></td>
<td><a class="billing-remove" href="billing.php?remove=<?=urlencode($x['key'])?>" title="Remove this item from the bill" onclick="return confirm('Remove this item from the bill?')">✕</a></td>
</tr>
<?php endforeach;?>
</tbody>
</table>
</div>
<div class="billing-summary"><div class="billing-summary-line"><span>Subtotal</span><strong>₹<?=number_format($subtotal,2)?></strong></div></div>
<form method="post"><input type="hidden" name="csrf_token" value="<?=h(csrf_token())?>"><input type="hidden" name="checkout" value="1"><div class="admin-form-grid"><div class="admin-field"><label>Customer</label><input name="customer_name" value="Walk-in Customer" required></div><div class="admin-field"><label>Phone</label><input name="phone" value="0000000000"></div><div class="admin-field"><label>Email</label><input type="email" name="email" value="walkin@local"></div><div class="admin-field"><label>Address</label><input name="address" value="Store counter"></div><div class="admin-field"><label>Discount (%)</label><input id="discount" type="number" name="discount_percent" min="0" max="100" step=".01" value="0"></div><div class="admin-field"><label>Payment</label><select name="payment_method"><option value="cash">Cash Payment</option><option value="upi_qr">UPI Payment</option></select></div></div><div class="billing-summary"><div class="billing-summary-line"><span>Discount</span><strong id="discountValue">- ₹0.00</strong></div><div class="billing-total"><span>Total Payable</span><strong id="grandTotal">₹<?=number_format($subtotal,2)?></strong></div></div><div class="payment-grid"><button type="submit" name="checkout" value="1" class="active">Checkout & Create Bill</button><a class="admin-btn" href="billing.php?clear=1">Clear</a></div></form><?php else:?><div class="admin-empty">Your bill is empty.<br>Add products from the left.</div><?php endif;?></div></section></div>
<script>
const bs=document.getElementById('billSearch');
const categoryFilter=document.getElementById('billCategory');
const billingRows=Array.from(document.querySelectorAll('.billing-row'));
const noProducts=document.getElementById('billingNoProducts');
function filterBillingProducts(){
    const query=(bs?.value||'').trim().toLowerCase();
    const category=categoryFilter?.value||'';
    let visibleCount=0;
    billingRows.forEach(row=>{
        const matchesName=(row.dataset.name||'').includes(query);
        const matchesCategory=!category||row.dataset.category===category;
        row.hidden=!(matchesName&&matchesCategory);
        if(!row.hidden) visibleCount++;
    });
    noProducts.hidden=visibleCount>0;
}
bs?.addEventListener('input',filterBillingProducts);
categoryFilter?.addEventListener('change',filterBillingProducts);
document.querySelectorAll('.billing-row form').forEach(form=>{
    const variantSelect=form.querySelector('.variant-select');
    const saleMode=form.querySelector('.sale-mode');
    const saleValue=form.querySelector('.sale-value');
    if(!saleMode||!saleValue)return;
    function syncVariantState(){
        const usingVariant=variantSelect&&variantSelect.value!=='';
        if(usingVariant){saleMode.disabled=true;saleValue.step='1';saleValue.value='1';saleValue.title='Number of packs';}
        else{saleMode.disabled=false;saleValue.step='0.01';saleValue.title='';}
    }
    variantSelect?.addEventListener('change',syncVariantState);
    syncVariantState();
});
const d=document.getElementById('discount'),dv=document.getElementById('discountValue'),gt=document.getElementById('grandTotal'),sub=<?=json_encode($subtotal)?>;
function calc(){
    const p=Math.min(100,Math.max(0,parseFloat(d?.value||0)));
    const x=sub*p/100;
    dv.textContent='- ₹'+x.toFixed(2);
    gt.textContent='₹'+(sub-x).toFixed(2);
}
d?.addEventListener('input',calc);
</script>
<?php include __DIR__.'/includes/admin_footer.php';
