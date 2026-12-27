-- OPTIONAL starter names. Import once AFTER database/migrations/002_catalog.sql.
-- No price values are supplied. Existing matching names are preserved.
START TRANSACTION;
INSERT INTO laundry_categories (name) VALUES
('Men'),('Women'),('Household'),('Other')
ON DUPLICATE KEY UPDATE name = laundry_categories.name;
INSERT INTO laundry_services (name) VALUES
('Wash & Fold'),('Wash & Iron'),('Ironing'),('Dry Cleaning')
ON DUPLICATE KEY UPDATE name = laundry_services.name;
INSERT INTO laundry_items (category_id,name)
SELECT c.id, starters.item_name
FROM laundry_categories c
JOIN (
    SELECT 'Men' AS category_name, 'T-Shirt' AS item_name
    UNION ALL SELECT 'Men','Trouser'
    UNION ALL SELECT 'Men','Shirt'
    UNION ALL SELECT 'Men','Jeans'
    UNION ALL SELECT 'Men','Shorts'
    UNION ALL SELECT 'Women','Saree'
    UNION ALL SELECT 'Women','Salwar Suit'
    UNION ALL SELECT 'Women','Ladies Top'
    UNION ALL SELECT 'Women','Kurti'
    UNION ALL SELECT 'Women','Dress'
    UNION ALL SELECT 'Household','Bedsheet'
    UNION ALL SELECT 'Household','Towel'
    UNION ALL SELECT 'Household','Curtain'
    UNION ALL SELECT 'Other','Other Item'
) AS starters ON starters.category_name = c.name
ON DUPLICATE KEY UPDATE name = laundry_items.name;
COMMIT;
