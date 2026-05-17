<?php
namespace Opencart\Catalog\Model\Extension\OcFilter\Module;

class OcFilter extends \Opencart\System\Engine\Model {
    private const SUPPORTED_LANGUAGE_IDS = [1, 2, 3];

    public function ensureIndex(): void {
        $this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "oc_filter_index` (
            `filter_index_id` INT(11) NOT NULL AUTO_INCREMENT,
            `product_id` INT(11) NOT NULL,
            `category_id` INT(11) NOT NULL DEFAULT '0',
            `attribute_id` INT(11) NOT NULL,
            `language_id` INT(11) NOT NULL,
            `value_hash` CHAR(32) NOT NULL,
            `value_text` TEXT NOT NULL,
            `date_modified` DATETIME NOT NULL,
            PRIMARY KEY (`filter_index_id`),
            KEY `idx_category_attribute_language` (`category_id`, `attribute_id`, `language_id`),
            KEY `idx_attribute_value_language` (`attribute_id`, `value_hash`, `language_id`),
            KEY `idx_product` (`product_id`)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function isIndexEmpty(): bool {
        $this->ensureIndex();
        $query = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "oc_filter_index`");

        return !(int)$query->row['total'];
    }

    public function rebuildIndex(): void {
        $this->ensureIndex();
        $this->db->query("TRUNCATE TABLE `" . DB_PREFIX . "oc_filter_index`");

        $query = $this->db->query("SELECT pa.product_id, COALESCE(p2c.category_id, 0) AS category_id, pa.attribute_id, pa.language_id, TRIM(pa.text) AS value_text FROM `" . DB_PREFIX . "product_attribute` pa INNER JOIN `" . DB_PREFIX . "product` p ON (pa.product_id = p.product_id) LEFT JOIN `" . DB_PREFIX . "product_to_category` p2c ON (pa.product_id = p2c.product_id) WHERE p.status = '1' AND pa.language_id IN (" . $this->getLanguageIdList() . ") AND pa.text <> ''");

        foreach ($query->rows as $row) {
            foreach ($this->splitValues((string)$row['value_text']) as $value) {
                $this->db->query("INSERT INTO `" . DB_PREFIX . "oc_filter_index` SET product_id = '" . (int)$row['product_id'] . "', category_id = '" . (int)$row['category_id'] . "', attribute_id = '" . (int)$row['attribute_id'] . "', language_id = '" . (int)$row['language_id'] . "', value_hash = '" . $this->db->escape(md5($value)) . "', value_text = '" . $this->db->escape($value) . "', date_modified = NOW()");
            }
        }

        $this->cache->delete('oc_filter');
    }

    public function getFilterGroups(array $attribute_ids, int $category_id, int $language_id, int $limit = 100): array {
        $this->ensureIndex();

        if (!$attribute_ids) {
            return [];
        }

        $sql = "SELECT fi.attribute_id, ad.name AS attribute_name, fi.value_hash, fi.value_text, COUNT(DISTINCT fi.product_id) AS total FROM `" . DB_PREFIX . "oc_filter_index` fi LEFT JOIN `" . DB_PREFIX . "attribute_description` ad ON (fi.attribute_id = ad.attribute_id AND ad.language_id = '" . (int)$language_id . "') WHERE fi.language_id = '" . (int)$language_id . "' AND fi.attribute_id IN (" . implode(',', array_map('intval', $attribute_ids)) . ")";

        if ($category_id) {
            $sql .= " AND fi.category_id = '" . (int)$category_id . "'";
        }

        $sql .= " GROUP BY fi.attribute_id, fi.value_hash ORDER BY ad.name, fi.value_text LIMIT " . (int)$limit;
        $query = $this->db->query($sql);
        $groups = [];

        foreach ($query->rows as $row) {
            $attribute_id = (int)$row['attribute_id'];

            if (!isset($groups[$attribute_id])) {
                $groups[$attribute_id] = [
                    'attribute_id' => $attribute_id,
                    'name' => $row['attribute_name'],
                    'values' => []
                ];
            }

            $groups[$attribute_id]['values'][] = [
                'hash' => $row['value_hash'],
                'text' => $row['value_text'],
                'total' => (int)$row['total']
            ];
        }

        return array_values($groups);
    }

    public function getFilteredProductIds(array $selected, int $category_id, int $language_id, int $start = 0, int $limit = 12): array {
        $ids = $this->queryProductIds($selected, $category_id, $language_id, $start, $limit);

        return array_column($ids, 'product_id');
    }

    public function getTotalFilteredProducts(array $selected, int $category_id, int $language_id): int {
        $rows = $this->queryProductIds($selected, $category_id, $language_id, 0, 0);

        return count($rows);
    }

    private function queryProductIds(array $selected, int $category_id, int $language_id, int $start, int $limit): array {
        $this->ensureIndex();
        $where = ["fi.language_id = '" . (int)$language_id . "'"];

        if ($category_id) {
            $where[] = "fi.category_id = '" . (int)$category_id . "'";
        }

        if ($selected) {
            $clauses = [];

            foreach ($selected as $attribute_id => $hash) {
                if ($hash !== '') {
                    $clauses[] = "(fi.attribute_id = '" . (int)$attribute_id . "' AND fi.value_hash = '" . $this->db->escape($hash) . "')";
                }
            }

            if ($clauses) {
                $where[] = '(' . implode(' OR ', $clauses) . ')';
            }
        }

        $sql = "SELECT fi.product_id FROM `" . DB_PREFIX . "oc_filter_index` fi INNER JOIN `" . DB_PREFIX . "product` p ON (fi.product_id = p.product_id) WHERE " . implode(' AND ', $where) . " AND p.status = '1' AND p.date_available <= NOW() GROUP BY fi.product_id";

        if ($selected) {
            $sql .= " HAVING COUNT(DISTINCT fi.attribute_id) = '" . count(array_filter($selected)) . "'";
        }

        $sql .= " ORDER BY p.sort_order ASC, LCASE((SELECT pd.name FROM `" . DB_PREFIX . "product_description` pd WHERE pd.product_id = p.product_id AND pd.language_id = '" . (int)$language_id . "')) ASC";

        if ($limit) {
            $sql .= " LIMIT " . (int)$start . "," . (int)$limit;
        }

        return $this->db->query($sql)->rows;
    }

    private function getLanguageIdList(): string {
        return implode(',', array_map('intval', self::SUPPORTED_LANGUAGE_IDS));
    }

    private function splitValues(string $text): array {
        $parts = preg_split('/\s*(?:\r?\n|,|;|\/|\|)\s*/u', strip_tags(html_entity_decode($text, ENT_QUOTES, 'UTF-8')));
        $values = [];

        foreach ($parts as $part) {
            $part = trim($part);

            if ($part !== '') {
                $values[mb_strtolower($part, 'UTF-8')] = $part;
            }
        }

        return array_values($values);
    }
}
