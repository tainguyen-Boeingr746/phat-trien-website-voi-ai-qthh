-- Store the checkout distance and the finalized shipper earnings snapshot per order.

SET @distance_column_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'delivery_distance_km'
);
SET @distance_column_sql = IF(
    @distance_column_exists = 0,
    'ALTER TABLE `orders` ADD COLUMN `delivery_distance_km` DECIMAL(8,2) NULL COMMENT ''Estimated delivery distance in kilometers'' AFTER `delivery_longitude`',
    'SELECT ''orders.delivery_distance_km already exists'' AS info'
);
PREPARE distance_column_stmt FROM @distance_column_sql;
EXECUTE distance_column_stmt;
DEALLOCATE PREPARE distance_column_stmt;

SET @rate_column_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'shipper_rate_per_km'
);
SET @rate_column_sql = IF(
    @rate_column_exists = 0,
    'ALTER TABLE `orders` ADD COLUMN `shipper_rate_per_km` INT UNSIGNED NULL DEFAULT NULL COMMENT ''Rate snapshot applied when delivery is completed'' AFTER `delivery_distance_km`',
    'SELECT ''orders.shipper_rate_per_km already exists'' AS info'
);
PREPARE rate_column_stmt FROM @rate_column_sql;
EXECUTE rate_column_stmt;
DEALLOCATE PREPARE rate_column_stmt;

SET @earning_column_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'shipper_earning'
);
SET @earning_column_sql = IF(
    @earning_column_exists = 0,
    'ALTER TABLE `orders` ADD COLUMN `shipper_earning` DECIMAL(12,2) NULL DEFAULT NULL COMMENT ''Finalized driver earning in VND'' AFTER `shipper_rate_per_km`',
    'SELECT ''orders.shipper_earning already exists'' AS info'
);
PREPARE earning_column_stmt FROM @earning_column_sql;
EXECUTE earning_column_stmt;
DEALLOCATE PREPARE earning_column_stmt;
