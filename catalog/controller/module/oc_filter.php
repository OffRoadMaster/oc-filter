<?php
namespace Opencart\Catalog\Controller\Extension\OcFilter\Module;

class OcFilter extends \Opencart\System\Engine\Controller {
    private const SUPPORTED_LANGUAGE_IDS = [1, 2, 3];

    public function index(array $setting): string {
        if (empty($setting['status'])) {
            return '';
        }

        $data = $this->load->language('extension/oc_filter/module/oc_filter');
        $this->load->model('extension/oc_filter/module/oc_filter');

        if (!empty($setting['auto_index']) && $this->model_extension_oc_filter_module_oc_filter->isIndexEmpty()) {
            $this->model_extension_oc_filter_module_oc_filter->rebuildIndex();
        }

        $category_id = $this->getCategoryId();
        $language_id = $this->getLanguageId();
        $attributes = array_map('intval', $setting['attributes'] ?? []);
        $selected = $this->getSelectedFilters();

        $data['heading_title'] = $setting['title'] ?: $this->language->get('heading_title');
        $data['groups'] = $this->model_extension_oc_filter_module_oc_filter->getFilterGroups($attributes, $category_id, $language_id, (int)($setting['limit'] ?? 100));
        $data['selected'] = $selected;
        $data['show_counts'] = !empty($setting['show_counts']);
        $data['ajax_url'] = $this->url->link('extension/oc_filter/module/oc_filter.products');
        $data['ajax_container'] = $setting['ajax_container'] ?? '#product-list';
        $data['pagination_container'] = $setting['pagination_container'] ?? '.pagination, .text-end';
        $data['category_id'] = $category_id;

        $this->document->addStyle('extension/oc_filter/catalog/view/stylesheet/oc_filter/oc_filter.css');
        $this->document->addScript('extension/oc_filter/catalog/view/javascript/oc_filter/oc_filter.js');

        return $this->load->view('extension/oc_filter/module/oc_filter', $data);
    }

    public function products(): void {
        $this->load->language('extension/oc_filter/module/oc_filter');
        $this->load->model('extension/oc_filter/module/oc_filter');
        $this->load->model('catalog/product');
        $this->load->model('tool/image');

        $selected = $this->getSelectedFilters();
        $language_id = $this->getLanguageId();
        $category_id = isset($this->request->get['category_id']) ? (int)$this->request->get['category_id'] : $this->getCategoryId();
        $page = max(1, (int)($this->request->get['page'] ?? 1));
        $limit = (int)($this->request->get['limit'] ?? $this->config->get('config_pagination'));
        $start = ($page - 1) * $limit;

        $product_ids = $this->model_extension_oc_filter_module_oc_filter->getFilteredProductIds($selected, $category_id, $language_id, $start, $limit);
        $total = $this->model_extension_oc_filter_module_oc_filter->getTotalFilteredProducts($selected, $category_id, $language_id);
        $products = [];

        foreach ($product_ids as $product_id) {
            $result = $this->model_catalog_product->getProduct((int)$product_id);

            if (!$result) {
                continue;
            }

            $image = $result['image'] ? $this->model_tool_image->resize($result['image'], $this->config->get('config_image_product_width'), $this->config->get('config_image_product_height')) : $this->model_tool_image->resize('placeholder.png', $this->config->get('config_image_product_width'), $this->config->get('config_image_product_height'));
            $price = false;

            if ($this->customer->isLogged() || !$this->config->get('config_customer_price')) {
                $price = $this->currency->format($this->tax->calculate($result['price'], $result['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);
            }

            $special = false;

            if ((float)$result['special']) {
                $special = $this->currency->format($this->tax->calculate($result['special'], $result['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);
            }

            $products[] = [
                'product_id' => $result['product_id'],
                'thumb' => $image,
                'name' => $result['name'],
                'description' => oc_substr(trim(strip_tags(html_entity_decode($result['description'], ENT_QUOTES, 'UTF-8'))), 0, (int)$this->config->get('config_product_description_length')) . '..',
                'price' => $price,
                'special' => $special,
                'href' => $this->url->link('product/product', 'product_id=' . $result['product_id'])
            ];
        }

        $pagination = new \Opencart\System\Library\Pagination();
        $pagination->total = $total;
        $pagination->page = $page;
        $pagination->limit = $limit;
        $pagination->url = $this->url->link('extension/oc_filter/module/oc_filter.products', $this->buildQuery(['page' => '{page}', 'category_id' => $category_id]));

        $data = [
            'products' => $products,
            'pagination' => $pagination->render(),
            'results' => sprintf($this->language->get('text_pagination'), ($total) ? (($page - 1) * $limit) + 1 : 0, ((($page - 1) * $limit) > ($total - $limit)) ? $total : ((($page - 1) * $limit) + $limit), $total, ceil($total / $limit)),
            'text_no_products' => $this->language->get('text_no_products'),
            'cart' => $this->url->link('common/cart.info')
        ];

        $json = ['html' => $this->load->view('extension/oc_filter/module/oc_filter_products', $data)];

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }


    private function getLanguageId(): int {
        $language_id = (int)$this->config->get('config_language_id');

        return in_array($language_id, self::SUPPORTED_LANGUAGE_IDS, true) ? $language_id : 1;
    }

    private function getSelectedFilters(): array {
        $filters = $this->request->get['ocf'] ?? [];
        $selected = [];

        if (is_array($filters)) {
            foreach ($filters as $attribute_id => $hash) {
                if (preg_match('/^[a-f0-9]{32}$/', (string)$hash)) {
                    $selected[(int)$attribute_id] = (string)$hash;
                }
            }
        }

        return $selected;
    }

    private function getCategoryId(): int {
        if (!empty($this->request->get['path'])) {
            $parts = explode('_', (string)$this->request->get['path']);
            return (int)end($parts);
        }

        return (int)($this->request->get['category_id'] ?? 0);
    }

    private function buildQuery(array $extra = []): string {
        $query = [];

        foreach ($this->getSelectedFilters() as $attribute_id => $hash) {
            $query['ocf[' . $attribute_id . ']'] = $hash;
        }

        foreach ($extra as $key => $value) {
            $query[$key] = $value;
        }

        return http_build_query($query);
    }
}
