<?php

namespace Webmatrik\Integrations;

class BayutWhatsapp extends AbstractIntegration
{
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
        $this->method = 'whatsapp_leads';
    }

    public function fetchWhatsappLeads()
    {
        foreach (self::$branches as $branch) {
            $this->branch = $branch;

            try {
                $data = $this->sendCurlRequest($this->method, $this->url, $branch);
            } catch (\Throwable $e) {
                \Bitrix\Main\Diag\Debug::writeToFile(
                    $e->getMessage(),
                    "BayutWhatsapp API Error [{$branch}] " . date('Y-m-d H:i:s'),
                    'bayutdubizzlepull.log'
                );
                continue;
            }

            if (empty($data) || !is_array($data)) {
                \Bitrix\Main\Diag\Debug::writeToFile(
                    $data,
                    "BayutWhatsapp Empty/Invalid Response [{$branch}] " . date('Y-m-d H:i:s'),
                    'bayutdubizzlepull.log'
                );
                continue;
            }

            \Bitrix\Main\Diag\Debug::writeToFile(
                $data,
                "BayutWhatsapp Response [{$branch}] " . date('Y-m-d H:i:s'),
                'bayutdubizzlepull.log'
            );

            foreach ($data as $value) {
                try {
                    $this->receiverNumber = '';
                    $this->leadid         = $value['lead_id'] ?? '';
                    $this->agentEmail     = $value['agent_details']['email'] ?? $value['agent_email'] ?? $value['agent']['email'] ?? '';

                    $inquirer = $value['detail']
                        ?? $value['inquirer_details']
                        ?? $value['enquirer_details']
                        ?? $value['inquirer']
                        ?? $value['enquirer']
                        ?? [];

                    $this->name = $value['client_name']
                        ?? $value['name']
                        ?? $inquirer['actor_name']
                        ?? $inquirer['name']
                        ?? $inquirer['full_name']
                        ?? '';

                    $this->phone = $value['client_phone']
                        ?? $value['client_cell']
                        ?? $value['phone']
                        ?? $value['cell']
                        ?? $value['mobile']
                        ?? $inquirer['cell']
                        ?? $inquirer['phone']
                        ?? $inquirer['phone_number']
                        ?? $inquirer['cell_number']
                        ?? $inquirer['mobile']
                        ?? '';

                    $this->email = $value['client_email']
                        ?? $value['email']
                        ?? $inquirer['email']
                        ?? '';

                    $this->comment = $value['message']
                        ?? $inquirer['message']
                        ?? $value['comment']
                        ?? '';

                    $cleanPhone = preg_replace('/[^0-9]/', '', (string)$this->phone);
                    $cleanEmail = trim((string)$this->email);
                    $hasPhone = strlen($cleanPhone) >= 7;
                    $hasEmail = !empty($cleanEmail) && !in_array(strtolower($cleanEmail), ['null', 'none', '-', '.'], true) && str_contains($cleanEmail, '@');

                    if (!$hasPhone && !$hasEmail) {
                        continue;
                    }

                    $listing = $value['listing_details'] ?? [];
                    $this->proprefufval = $value['property_reference'] ?? $value['listing_reference'] ?? $listing['listing_reference'] ?? '';
                    $this->proplinkufval = $value['listing_url'] ?? $listing['listing_url'] ?? '';

                    if (empty($this->proplinkufval) && !empty($this->comment)) {
                        if (preg_match('/(https?:\/\/[^\s]+)/i', $this->comment, $m)) {
                            $this->proplinkufval = trim($m[1]);
                        }
                    }

                    if (empty($this->proprefufval) && !empty($this->comment)) {
                        if (preg_match('/(?:Reference\s*(?:no\.?|number)?|Ref\.?)\s*[:#]?\s*([A-Za-z0-9\-_]+)/i', $this->comment, $m)) {
                            $this->proprefufval = trim($m[1]);
                        }
                    }

                    if (empty($this->leadid)) {
                        $this->leadid = 'bayut_whatsapp_' . md5(($this->phone ?: $this->email) . '|' . ($value['date_time'] ?? '') . '|' . $this->proprefufval);
                    }

                    $this->contactlinkval = $value['contact_link'] ?? $value['whatsapp_link'] ?? '';

                    $titleSuffix = !empty($this->phone) ? $this->phone : (!empty($this->email) ? $this->email : ($this->proprefufval ?: $this->leadid));
                    $this->title = 'BayutWhatsapp_' . (!empty($this->name) ? $this->name : 'Client') . '_' . $titleSuffix;

                    $this->createDeal('whatsapp');
                } catch (\Throwable $e) {
                    \Bitrix\Main\Diag\Debug::writeToFile(
                        [
                            'error' => $e->getMessage(),
                            'whatsapp_data' => $value
                        ],
                        "BayutWhatsapp Deal Create Error [{$branch}] " . date('Y-m-d H:i:s'),
                        'bayutdubizzlepull.log'
                    );
                    continue;
                }
            }
        }
    }
}
