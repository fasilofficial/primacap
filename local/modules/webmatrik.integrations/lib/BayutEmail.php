<?php

namespace Webmatrik\Integrations;

class BayutEmail extends AbstractIntegration
{
    protected $title;
    protected $name;
    protected $email;
    protected $phone;
    protected $proprefufval;
    protected $comment;
    protected $url;
    protected $method;

    protected static array $branches = [
        'offplan',
        'secondary',
    ];

    public function __construct()
    {
        parent::__construct();
        $this->url = static::getModuleOption('main_Bayut_API_URL', '');
        $this->source = static::getModuleOption('main_Bayut_Source', '');
        $this->method = 'leads';
    }

    public function fetchEmailLeads()
    {
        foreach (self::$branches as $branch) {
            $this->branch = $branch;

            try {
                $data = $this->sendCurlRequest($this->method, $this->url, $branch);
            } catch (\Throwable $e) {
                \Bitrix\Main\Diag\Debug::writeToFile(
                    $e->getMessage(),
                    "BayutEmail API Error [{$branch}] " . date('Y-m-d H:i:s'),
                    'bayutdubizzlepull.log'
                );
                continue;
            }

            if (empty($data) || !is_array($data)) {
                \Bitrix\Main\Diag\Debug::writeToFile(
                    $data,
                    "BayutEmail Empty/Invalid Response [{$branch}] " . date('Y-m-d H:i:s'),
                    'bayutdubizzlepull.log'
                );
                continue;
            }

            \Bitrix\Main\Diag\Debug::writeToFile(
                $data,
                "BayutEmail Response [{$branch}] " . date('Y-m-d H:i:s'),
                'bayutdubizzlepull.log'
            );

            foreach ($data as $value) {
                try {
                    $this->receiverNumber = '';
                    $this->proprefufval   = $value['property_reference'] ?? '';
                    $this->agentEmail     = $value['agent_details']['email'] ?? $value['agent_email'] ?? $value['agent']['email'] ?? '';
                    $this->email          = $value['client_email'] ?? $value['email'] ?? '';
                    $this->name           = $value['client_name'] ?? $value['name'] ?? '';
                    $this->phone          = $value['client_phone'] ?? $value['phone'] ?? '';

                    $cleanPhone = preg_replace('/[^0-9]/', '', (string)$this->phone);
                    $cleanEmail = trim((string)$this->email);
                    if (strlen($cleanPhone) < 7 && (empty($cleanEmail) || !str_contains($cleanEmail, '@'))) {
                        continue;
                    }

                    $this->comment       = $value['message'] ?? '';
                    $this->proplinkufval = $value['listing_url'] ?? '';
                    if (empty($this->proplinkufval) && !empty($this->comment)) {
                        if (preg_match('/(https?:\/\/[^\s]+)/i', $this->comment, $m)) {
                            $this->proplinkufval = trim($m[1]);
                        }
                    }

                    $this->leadid = $value['lead_id'] ?? '';
                    if (empty($this->leadid)) {
                        $this->leadid = 'bayut_email_' . md5(($this->email ?: $this->phone) . '|' . ($value['date_time'] ?? '') . '|' . $this->proprefufval);
                    }
                    $titleSuffix  = !empty($this->email) ? $this->email : (!empty($this->phone) ? $this->phone : ($this->proprefufval ?: $this->leadid));
                    $this->title  = 'BayutEmail_' . (!empty($this->name) ? $this->name : 'Client') . '_' . $titleSuffix;

                    $this->createDeal('email');
                } catch (\Throwable $e) {
                    \Bitrix\Main\Diag\Debug::writeToFile(
                        [
                            'error' => $e->getMessage(),
                            'lead_data' => $value
                        ],
                        "BayutEmail Deal Create Error [{$branch}] " . date('Y-m-d H:i:s'),
                        'bayutdubizzlepull.log'
                    );
                    continue;
                }
            }
        }
    }
}
