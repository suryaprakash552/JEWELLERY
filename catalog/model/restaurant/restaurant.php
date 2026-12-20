<?php
namespace Opencart\Catalog\Model\Restaurant;

class Restaurant extends \Opencart\System\Engine\Model {

    public function getRestaurants($pincode = '', $is_veg = '') {
        $sql = "SELECT * FROM `" . DB_PREFIX . "restuarant` WHERE status = 1";
        
        if (!empty($pincode)) {
            $sql .= " AND FIND_IN_SET('" . $this->db->escape(trim($pincode)) . "', pincode)";
        }
        
        if ($is_veg !== '' && $is_veg !== null) {
            $sql .= " AND is_veg = '" . (int)$is_veg . "'";
        }
        
        $sql .= " ORDER BY sequence ASC";
        
        $query = $this->db->query($sql);
        $restaurants = $query->rows;
        
        // Add banners and operation days to each restaurant
        foreach ($restaurants as &$restaurant) {
            $restaurant['banners'] = $this->getRestaurantBanners($restaurant['id']);
            $restaurant['operation_days'] = $this->getRestaurantOperationDays($restaurant['id']);
        }
        
        return $restaurants;
    }
    
    public function getRestaurantBanners($restaurant_id) {
        $query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "restaurant_banners` WHERE restaurant_id = '" . (int)$restaurant_id . "' AND status = 1 ORDER BY sorting ASC");
        return $query->rows;
    }
    
    public function getRestaurantOperationDays($restaurant_id) {
        $query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "restaurant_operation_days` WHERE restaurant_id = '" . (int)$restaurant_id . "' AND status = 1 ORDER BY FIELD(day, 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday')");
        return $query->rows;
    }
    
    public function getChickypaaRestaurants($pincode = '', $is_veg = '') {
        $this->ensureIsChickypaaColumn();

        $sql = "SELECT * FROM `" . DB_PREFIX . "restuarant` WHERE status = 1 AND is_chickypaa = 1";
        
        if (!empty($pincode)) {
            $sql .= " AND FIND_IN_SET('" . $this->db->escape(trim($pincode)) . "', pincode)";
        }
        
        if ($is_veg !== '' && $is_veg !== null) {
            $sql .= " AND is_veg = '" . (int)$is_veg . "'";
        }
        
        $sql .= " ORDER BY sequence ASC";
        
        $query = $this->db->query($sql);
        $restaurants = $query->rows;
        
        // Add banners and operation days to each restaurant
        foreach ($restaurants as &$restaurant) {
            $restaurant['banners'] = $this->getRestaurantBanners($restaurant['id']);
            $restaurant['operation_days'] = $this->getRestaurantOperationDays($restaurant['id']);
        }
        
        return $restaurants;
    }

    public function getTopRatedRestaurants($pincode = '', $is_veg = '') {
        $sql = "SELECT * FROM `" . DB_PREFIX . "restuarant` WHERE status = 1 AND rating > 3.5";
        
        if (!empty($pincode)) {
            $sql .= " AND FIND_IN_SET('" . $this->db->escape(trim($pincode)) . "', pincode)";
        }
        
        if ($is_veg !== '' && $is_veg !== null) {
            $sql .= " AND is_veg = '" . (int)$is_veg . "'";
        }
        
        $sql .= " ORDER BY rating DESC, sequence ASC";
        
        $query = $this->db->query($sql);
        $restaurants = $query->rows;
        
        // Add banners and operation days to each restaurant
        foreach ($restaurants as &$restaurant) {
            $restaurant['banners'] = $this->getRestaurantBanners($restaurant['id']);
            $restaurant['operation_days'] = $this->getRestaurantOperationDays($restaurant['id']);
        }
        
        return $restaurants;
    }

    public function getOfferBanners($pincode = '', $is_veg = '', $promotionOnly = false) {
        $table = DB_PREFIX . 'offer_banners';

        // Ensure table exists (created by offer_banners.php admin page)
        $tableCheck = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape($table) . "'");
        if ($tableCheck->num_rows == 0) {
            return [];
        }

        // Ensure promotion_banner column exists
        $colCheck = $this->db->query("SHOW COLUMNS FROM `" . $table . "` LIKE 'promotion_banner'");
        if ($colCheck->num_rows == 0) {
            $this->db->query("ALTER TABLE `" . $table . "` ADD COLUMN `promotion_banner` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_default`");
        }

        // Get restaurant IDs matching location filters (same as getRestaurants)
        $sql = "SELECT id FROM `" . DB_PREFIX . "restuarant` WHERE status = 1";
        if (!empty($pincode)) {
            $sql .= " AND FIND_IN_SET('" . $this->db->escape(trim($pincode)) . "', pincode)";
        }
        if ($is_veg !== '' && $is_veg !== null) {
            $sql .= " AND is_veg = '" . (int)$is_veg . "'";
        }
        $query = $this->db->query($sql);
        $restaurantIds = array_map('intval', array_column($query->rows, 'id'));

        $bannerSql = "SELECT * FROM `" . $table . "` WHERE status = 1";
        if ($promotionOnly) {
            $bannerSql .= " AND promotion_banner = 1";
        } else {
            $bannerSql .= " AND promotion_banner = 0";
        }
        $bannerSql .= " ORDER BY sort_order ASC, id ASC";
        $banners = $this->db->query($bannerSql)->rows;

        $now = time();
        $today = strtolower(date('l'));
        $currentTime = date('H:i:s');

        $active = [];
        $defaults = [];

        foreach ($banners as $banner) {
            // Restaurant/location match: empty restaurant_ids = all restaurants
            if (!empty($banner['restaurant_ids'])) {
                $bannerRestIds = array_filter(array_map('intval', explode(',', $banner['restaurant_ids'])));
                if (empty(array_intersect($bannerRestIds, $restaurantIds))) {
                    continue;
                }
            }

            // Schedule check
            $isActive = true;

            if (!empty($banner['offer_from']) && $now < strtotime($banner['offer_from'])) {
                $isActive = false;
            }
            if (!empty($banner['offer_to']) && $now > strtotime($banner['offer_to'])) {
                $isActive = false;
            }

            if ($isActive && !empty($banner['offer_days'])) {
                $days = array_map('strtolower', array_map('trim', explode(',', $banner['offer_days'])));
                if (!in_array($today, $days)) {
                    $isActive = false;
                }
            }

            if ($isActive && (!empty($banner['offer_time_from']) || !empty($banner['offer_time_to']))) {
                $from = !empty($banner['offer_time_from']) ? substr($banner['offer_time_from'], 0, 8) : '00:00:00';
                $to = !empty($banner['offer_time_to']) ? substr($banner['offer_time_to'], 0, 8) : '23:59:59';
                // Handle overnight windows (e.g. 22:00 - 02:00)
                if ($from <= $to) {
                    if ($currentTime < $from || $currentTime > $to) {
                        $isActive = false;
                    }
                } else {
                    if ($currentTime < $from && $currentTime > $to) {
                        $isActive = false;
                    }
                }
            }

            if ($isActive) {
                $active[] = $banner;
            } elseif (!empty($banner['is_default'])) {
                $defaults[] = $banner;
            }
        }

        // Return active offer banners; fallback to default banners
        $result = !empty($active) ? $active : $defaults;

        // Attach restaurant details for each banner's restaurant_ids
        foreach ($result as &$banner) {
            $banner['restaurants'] = [];
            if (!empty($banner['restaurant_ids'])) {
                $ids = array_filter(array_map('intval', explode(',', $banner['restaurant_ids'])));
                if (!empty($ids)) {
                    $idList = implode(',', $ids);
                    $restQuery = $this->db->query("SELECT id, name, url, logo FROM `" . DB_PREFIX . "restuarant` WHERE id IN (" . $idList . ")");
                    $banner['restaurants'] = $restQuery->rows;
                }
            }
        }
        unset($banner);

        return $result;
    }

    public function getPromotions($pincode = '', $is_veg = '') {
        $table = DB_PREFIX . 'restaurant_media';

        // Ensure table exists (created by media_upload.php admin page)
        $tableCheck = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape($table) . "'");
        if ($tableCheck->num_rows == 0) {
            return [];
        }

        // Get restaurant IDs matching location filters (same as getRestaurants)
        $sql = "SELECT id FROM `" . DB_PREFIX . "restuarant` WHERE status = 1";
        if (!empty($pincode)) {
            $sql .= " AND FIND_IN_SET('" . $this->db->escape(trim($pincode)) . "', pincode)";
        }
        if ($is_veg !== '' && $is_veg !== null) {
            $sql .= " AND is_veg = '" . (int)$is_veg . "'";
        }
        $query = $this->db->query($sql);
        $restaurantIds = array_map('intval', array_column($query->rows, 'id'));

        $media = $this->db->query("SELECT * FROM `" . $table . "` WHERE status = 1 ORDER BY id DESC")->rows;

        $result = [];
        foreach ($media as $item) {
            // Restaurant/location match: empty restaurant_ids = all restaurants
            if (!empty($item['restaurant_ids'])) {
                $itemRestIds = array_filter(array_map('intval', explode(',', $item['restaurant_ids'])));
                if (empty(array_intersect($itemRestIds, $restaurantIds))) {
                    continue;
                }
            }
            $result[] = $item;
        }

        // Attach restaurant details for each item
        foreach ($result as &$item) {
            $item['restaurants'] = [];
            if (!empty($item['restaurant_ids'])) {
                $ids = array_filter(array_map('intval', explode(',', $item['restaurant_ids'])));
                if (!empty($ids)) {
                    $idList = implode(',', $ids);
                    $restQuery = $this->db->query("SELECT id, name, logo FROM `" . DB_PREFIX . "restuarant` WHERE id IN (" . $idList . ")");
                    $item['restaurants'] = $restQuery->rows;
                }
            }
        }
        unset($item);

        return $result;
    }

    public function getRestaurant($restaurant_id) {
        $query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "restuarant` WHERE id = '" . (int)$restaurant_id . "'");
        
        if ($query->num_rows) {
            $restaurant = $query->row;
            $restaurant['pincodes'] = array_values(array_filter(array_map('trim', explode(',', (string)$restaurant['pincode']))));
            $restaurant['banners'] = $this->getRestaurantBanners($restaurant['id']);
            $restaurant['operation_days'] = $this->getRestaurantOperationDays($restaurant['id']);
            return $restaurant;
        }
        
        return null;
    }

    public function addRestaurant($data) {
        $this->ensureIsChickypaaColumn();
        $this->db->query("START TRANSACTION");

        try {
            $this->db->query("INSERT INTO `" . DB_PREFIX . "restuarant` SET 
                name = '" . $this->db->escape($data['name']) . "',
                url = '" . $this->db->escape($data['url'] ?? '') . "',
                location = '" . $this->db->escape($data['location'] ?? '') . "',
                address = '" . $this->db->escape($data['address'] ?? '') . "',
                logo = '" . $this->db->escape($data['logo'] ?? '') . "',
                sequence = '" . (int)($data['sequence'] ?? 0) . "',
                pincode = '" . $this->db->escape($this->normalizePincodes($data['pincode'] ?? '')) . "',
                is_veg = '" . (int)($data['is_veg'] ?? 0) . "',
                is_chickypaa = '" . (int)($data['is_chickypaa'] ?? 0) . "',
                rating = '" . (float)($data['rating'] ?? 0) . "',
                status = '" . (int)($data['status'] ?? 1) . "'
            ");

            $restaurant_id = $this->db->getLastId();

            $this->insertRestaurantBanners($restaurant_id, $data['banners'] ?? []);
            $this->insertRestaurantOperationDays($restaurant_id, $data['operation_days'] ?? []);

            $this->db->query("COMMIT");

            return $restaurant_id;
        } catch (\Exception $e) {
            $this->db->query("ROLLBACK");
            throw $e;
        }
    }

    public function editRestaurant($data) {
        $this->ensureIsChickypaaColumn();
        $restaurant_id = (int)$data['id'];

        $this->db->query("START TRANSACTION");

        try {
            $this->db->query("UPDATE `" . DB_PREFIX . "restuarant` SET 
                name = '" . $this->db->escape($data['name']) . "',
                url = '" . $this->db->escape($data['url'] ?? '') . "',
                location = '" . $this->db->escape($data['location'] ?? '') . "',
                address = '" . $this->db->escape($data['address'] ?? '') . "',
                logo = '" . $this->db->escape($data['logo'] ?? '') . "',
                sequence = '" . (int)($data['sequence'] ?? 0) . "',
                pincode = '" . $this->db->escape($this->normalizePincodes($data['pincode'] ?? '')) . "',
                is_veg = '" . (int)($data['is_veg'] ?? 0) . "',
                is_chickypaa = '" . (int)($data['is_chickypaa'] ?? 0) . "',
                rating = '" . (float)($data['rating'] ?? 0) . "',
                status = '" . (int)($data['status'] ?? 1) . "'
                WHERE id = '" . $restaurant_id . "'
            ");

            // Replace banners only if banners array is provided
            if (isset($data['banners'])) {
                $this->db->query("DELETE FROM `" . DB_PREFIX . "restaurant_banners` WHERE restaurant_id = '" . $restaurant_id . "'");
                $this->insertRestaurantBanners($restaurant_id, $data['banners']);
            }

            // Replace operation days only if operation_days array is provided
            if (isset($data['operation_days'])) {
                $this->db->query("DELETE FROM `" . DB_PREFIX . "restaurant_operation_days` WHERE restaurant_id = '" . $restaurant_id . "'");
                $this->insertRestaurantOperationDays($restaurant_id, $data['operation_days']);
            }

            $this->db->query("COMMIT");

            return true;
        } catch (\Exception $e) {
            $this->db->query("ROLLBACK");
            throw $e;
        }
    }

    public function deleteRestaurant($restaurant_id) {
        $restaurant_id = (int)$restaurant_id;

        $this->db->query("START TRANSACTION");

        try {
            $this->db->query("DELETE FROM `" . DB_PREFIX . "restaurant_banners` WHERE restaurant_id = '" . $restaurant_id . "'");
            $this->db->query("DELETE FROM `" . DB_PREFIX . "restaurant_operation_days` WHERE restaurant_id = '" . $restaurant_id . "'");
            $this->db->query("DELETE FROM `" . DB_PREFIX . "restuarant` WHERE id = '" . $restaurant_id . "'");

            $this->db->query("COMMIT");

            return true;
        } catch (\Exception $e) {
            $this->db->query("ROLLBACK");
            throw $e;
        }
    }

    private function ensureIsChickypaaColumn() {
        $table = DB_PREFIX . 'restuarant';
        $col = $this->db->query("SHOW COLUMNS FROM `" . $table . "` LIKE 'is_chickypaa'");
        if ($col->num_rows == 0) {
            $this->db->query("ALTER TABLE `" . $table . "` ADD COLUMN `is_chickypaa` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_veg`");
        }
    }

    private function normalizePincodes($pincode): string {
        if (is_array($pincode)) {
            $pincodes = $pincode;
        } else {
            $pincodes = explode(',', (string)$pincode);
        }

        $pincodes = array_values(array_unique(array_filter(array_map('trim', $pincodes), function ($code) {
            return $code !== '';
        })));

        return implode(',', $pincodes);
    }

    private function insertRestaurantBanners($restaurant_id, $banners) {
        if (empty($banners) || !is_array($banners)) {
            return;
        }

        foreach ($banners as $banner) {
            $this->db->query("INSERT INTO `" . DB_PREFIX . "restaurant_banners` SET 
                restaurant_id = '" . (int)$restaurant_id . "',
                image = '" . $this->db->escape($banner['image'] ?? '') . "',
                link = '" . $this->db->escape($banner['link'] ?? '') . "',
                sorting = '" . (int)($banner['sorting'] ?? 0) . "',
                status = '" . (int)($banner['status'] ?? 1) . "',
                date_added = NOW(),
                date_modified = NOW()
            ");
        }
    }

    private function insertRestaurantOperationDays($restaurant_id, $days) {
        if (empty($days) || !is_array($days)) {
            return;
        }

        foreach ($days as $day) {
            $this->db->query("INSERT INTO `" . DB_PREFIX . "restaurant_operation_days` SET 
                restaurant_id = '" . (int)$restaurant_id . "',
                day = '" . $this->db->escape($day['day'] ?? '') . "',
                opening_time = '" . $this->db->escape($day['opening_time'] ?? '00:00:00') . "',
                closing_time = '" . $this->db->escape($day['closing_time'] ?? '00:00:00') . "',
                status = '" . (int)($day['status'] ?? 1) . "',
                date_added = NOW(),
                date_modified = NOW()
            ");
        }
    }
}
