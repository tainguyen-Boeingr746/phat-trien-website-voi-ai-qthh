-- Migration: Bổ sung tọa độ GPS (latitude, longitude) cho toàn bộ 13 quán ăn tại Buôn Ma Thuột
-- Phục vụ tính khoảng cách và phí giao hàng chuẩn Grab (Haversine)

UPDATE `restaurants` SET `latitude` = 12.67950000, `longitude` = 108.05050000 WHERE `id` = 1;
UPDATE `restaurants` SET `latitude` = 12.66610000, `longitude` = 108.04550000 WHERE `id` = 2;
UPDATE `restaurants` SET `latitude` = 12.68120000, `longitude` = 108.04280000 WHERE `id` = 3;
UPDATE `restaurants` SET `latitude` = 12.67880000, `longitude` = 108.03720000 WHERE `id` = 4;
UPDATE `restaurants` SET `latitude` = 12.68050000, `longitude` = 108.03980000 WHERE `id` = 5;
UPDATE `restaurants` SET `latitude` = 12.67620000, `longitude` = 108.04310000 WHERE `id` = 6;
UPDATE `restaurants` SET `latitude` = 12.68210000, `longitude` = 108.03850000 WHERE `id` = 7;
UPDATE `restaurants` SET `latitude` = 12.69520000, `longitude` = 108.05280000 WHERE `id` = 8;
UPDATE `restaurants` SET `latitude` = 12.69240000, `longitude` = 108.04670000 WHERE `id` = 9;
UPDATE `restaurants` SET `latitude` = 12.68180000, `longitude` = 108.05240000 WHERE `id` = 10;
UPDATE `restaurants` SET `latitude` = 12.66950000, `longitude` = 108.04420000 WHERE `id` = 11;
UPDATE `restaurants` SET `latitude` = 12.67820000, `longitude` = 108.03680000 WHERE `id` = 12;
UPDATE `restaurants` SET `latitude` = 12.66250000, `longitude` = 108.03450000 WHERE `id` = 13;

