<?php
namespace Opencart\Admin\Controller\Extension\OcFilter\Module;

class OcFilter extends \Opencart\System\Engine\Controller {
    private const SUPPORTED_LANGUAGE_IDS = [1, 2, 3];

    private array $error = [];

    public function index(): void {
        $data = $this->load->language('extension/oc_filter/module/oc_filter');
        $this->document->setTitle($this->language->get('heading_title'));

        $this->load->model('setting/module');
        $this->load->model('extension/oc_filter/module/oc_filter');

        if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
            if (!isset($this->request->get['module_id'])) {
                $this->model_setting_module->addModule('oc_filter.oc_filter', $this->request->post);
            } else {
                $this->model_setting_module->editModule((int)$this->request->get['module_id'], $this->request->post);
            }

            if (!empty($this->request->post['auto_index'])) {
                $this->model_extension_oc_filter_module_oc_filter->rebuildIndex();
            }

            $this->session->data['success'] = $this->language->get('text_success');
            $this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module'));
        }

        $data['error_warning'] = $this->error['warning'] ?? '';
        $data['error_name'] = $this->error['name'] ?? '';
        $data['error_title'] = $this->error['title'] ?? '';
        $data['success'] = $this->session->data['success'] ?? '';
        unset($this->session->data['success']);

        $data['breadcrumbs'] = [];
        $data['breadcrumbs'][] = ['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])];
        $data['breadcrumbs'][] = ['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module')];
        $data['breadcrumbs'][] = ['text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/oc_filter/module/oc_filter', 'user_token=' . $this->session->data['user_token'] . (isset($this->request->get['module_id']) ? '&module_id=' . (int)$this->request->get['module_id'] : ''))];

        $data['save'] = $this->url->link('extension/oc_filter/module/oc_filter.save', 'user_token=' . $this->session->data['user_token']);
        $data['action'] = $data['breadcrumbs'][2]['href'];
        $data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module');
        $data['rebuild'] = $this->url->link('extension/oc_filter/module/oc_filter.rebuild', 'user_token=' . $this->session->data['user_token']);

        if (isset($this->request->get['module_id']) && ($this->request->server['REQUEST_METHOD'] != 'POST')) {
            $module_info = $this->model_setting_module->getModule((int)$this->request->get['module_id']);
        } else {
            $module_info = [];
        }

        $defaults = [
            'name' => 'OC Filter',
            'title' => 'Фильтр',
            'status' => 1,
            'show_counts' => 1,
            'auto_index' => 1,
            'attributes' => [],
            'ajax_container' => '#product-list',
            'pagination_container' => '.pagination, .text-end',
            'limit' => 100,
            'sort_order' => 0
        ];

        foreach ($defaults as $key => $value) {
            $data[$key] = $this->request->post[$key] ?? ($module_info[$key] ?? $value);
        }

        $data['attributes_all'] = $this->model_extension_oc_filter_module_oc_filter->getAttributes($this->getLanguageId());
        $data['header'] = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer'] = $this->load->controller('common/footer');

        $this->response->setOutput($this->load->view('extension/oc_filter/module/oc_filter', $data));
    }

    public function install(): void {
        $this->load->model('extension/oc_filter/module/oc_filter');
        $this->model_extension_oc_filter_module_oc_filter->install();
        $this->model_extension_oc_filter_module_oc_filter->rebuildIndex();

        $this->load->model('user/user_group');
        $this->model_user_user_group->addPermission($this->user->getGroupId(), 'access', 'extension/oc_filter/module/oc_filter');
        $this->model_user_user_group->addPermission($this->user->getGroupId(), 'modify', 'extension/oc_filter/module/oc_filter');
    }

    public function uninstall(): void {
        $this->load->model('extension/oc_filter/module/oc_filter');
        $this->model_extension_oc_filter_module_oc_filter->uninstall();
    }

    public function rebuild(): void {
        $this->load->language('extension/oc_filter/module/oc_filter');
        $json = [];

        if (!$this->user->hasPermission('modify', 'extension/oc_filter/module/oc_filter')) {
            $json['error'] = $this->language->get('error_permission');
        } else {
            $this->load->model('extension/oc_filter/module/oc_filter');
            $rows = $this->model_extension_oc_filter_module_oc_filter->rebuildIndex();
            $json['success'] = sprintf($this->language->get('text_index_success'), $rows);
        }

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }


    private function getLanguageId(): int {
        $language_id = (int)$this->config->get('config_language_id');

        return in_array($language_id, self::SUPPORTED_LANGUAGE_IDS, true) ? $language_id : 1;
    }

    protected function validate(): bool {
        if (!$this->user->hasPermission('modify', 'extension/oc_filter/module/oc_filter')) {
            $this->error['warning'] = $this->language->get('error_permission');
        }

        if ((oc_strlen($this->request->post['name'] ?? '') < 3) || (oc_strlen($this->request->post['name'] ?? '') > 64)) {
            $this->error['name'] = $this->language->get('error_name');
        }

        if ((oc_strlen($this->request->post['title'] ?? '') < 2) || (oc_strlen($this->request->post['title'] ?? '') > 64)) {
            $this->error['title'] = $this->language->get('error_title');
        }

        return !$this->error;
    }
}
