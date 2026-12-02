-- Normalize the public category without deleting any existing category rows.
-- Run once on the application database; rerunning is safe.

UPDATE vegetables
SET category = 'Exotic Vegetables'
WHERE LOWER(TRIM(category)) IN (
    'exotic vegitable',
    'exotic vegetable',
    'exotic vegitables',
    'exotic vegetables'
);

-- Preserve misspelled category rows as inactive legacy records. Renaming them
-- first avoids conflicts with the categories table's unique name constraint.
UPDATE categories
SET name = CONCAT('Legacy category ', id, ' - Exotic Vegetables'),
    is_active = 0
WHERE LOWER(TRIM(name)) IN (
    'exotic vegitable',
    'exotic vegetable',
    'exotic vegitables'
);

UPDATE categories
SET is_active = 1
WHERE LOWER(TRIM(name)) = 'exotic vegetables';

INSERT IGNORE INTO categories (name, sort_order, is_active)
SELECT 'Exotic Vegetables', COALESCE(MAX(sort_order), 0) + 1, 1
FROM categories;
