<?php
namespace Opencart\Admin\Model\Extension\OcFilter\Module;

class OcFilter extends \Opencart\System\Engine\Model {
    private const SUPPORTED_LANGUAGE_IDS = [1, 2, 3];

    public function install(): void {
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

    public function uninstall(): void {
        $this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "oc_filter_index`");
    }

    public function getAttributes(int $language_id): array {
        $query = $this->db->query("SELECT a.attribute_id, ad.name, agd.name AS attribute_group FROM `" . DB_PREFIX . "attribute` a LEFT JOIN `" . DB_PREFIX . "attribute_description` ad ON (a.attribute_id = ad.attribute_id AND ad.language_id = '" . (int)$language_id . "') LEFT JOIN `" . DB_PREFIX . "attribute_group_description` agd ON (a.attribute_group_id = agd.attribute_group_id AND agd.language_id = '" . (int)$language_id . "') ORDER BY agd.name, a.sort_order, ad.name");

        return $query->rows;
    }

    public function rebuildIndex(): int {
        $this->install();
        $this->db->query("TRUNCATE TABLE `" . DB_PREFIX . "oc_filter_index`");

        $query = $this->db->query("SELECT pa.product_id, COALESCE(p2c.category_id, 0) AS category_id, pa.attribute_id, pa.language_id, TRIM(pa.text) AS value_text FROM `" . DB_PREFIX . "product_attribute` pa INNER JOIN `" . DB_PREFIX . "product` p ON (pa.product_id = p.product_id) LEFT JOIN `" . DB_PREFIX . "product_to_category` p2c ON (pa.product_id = p2c.product_id) WHERE p.status = '1' AND pa.language_id IN (" . $this->getLanguageIdList() . ") AND pa.text <> ''");

        $rows = 0;

        foreach ($query->rows as $row) {
            $values = $this->splitValues((string)$row['value_text']);

            foreach ($values as $value) {
                $this->db->query("INSERT INTO `" . DB_PREFIX . "oc_filter_index` SET product_id = '" . (int)$row['product_id'] . "', category_id = '" . (int)$row['category_id'] . "', attribute_id = '" . (int)$row['attribute_id'] . "', language_id = '" . (int)$row['language_id'] . "', value_hash = '" . $this->db->escape(md5($value)) . "', value_text = '" . $this->db->escape($value) . "', date_modified = NOW()");
                $rows++;
            }
        }

        $this->cache->delete('oc_filter');

        return $rows;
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
