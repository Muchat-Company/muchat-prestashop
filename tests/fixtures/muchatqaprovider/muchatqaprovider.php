<?php
if (!defined('_PS_VERSION_')) {
    exit;
}
class Muchatqaprovider extends Module
{
    public function __construct()
    {
        $this->name = 'muchatqaprovider';
        $this->version = '1.0.0';
        $this->author = 'Muchat QA';
        $this->tab = 'others';
        parent::__construct();
        $this->displayName = 'Muchat test provider';
        $this->description = 'Synthetic customer phone and parcel for the compatibility suite.';
    }
    public function install()
    {
        return parent::install() && $this->registerHook(['actionMuchatCustomerPhone','actionMuchatOrderFields','actionMuchatOrderValues']);
    }
    public function hookActionMuchatCustomerPhone($params)
    {
        return ['number' => '۰۹۱۲۱۲۳۴۵۶۷', 'region' => 'IR', 'verified' => true];
    }
    public function hookActionMuchatOrderFields($params)
    {
        return ['parcel' => 'Courier receipt', 'service' => 'Service'];
    }
    public function hookActionMuchatOrderValues($params)
    {
        return ['parcel' => '000123', 'service' => 'Express'];
    }
}
