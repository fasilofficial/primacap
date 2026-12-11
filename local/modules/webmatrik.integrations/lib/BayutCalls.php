<?php

namespace Webmatrik\Integrations;

class BayutCalls extends AbstractIntegration
{
    protected $title;
    protected $phone;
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
        $this->method = 'call_logs';
    }

    public function fetchPhoneLeads()
    {
        foreach (self::$branches as $branch) {
            $this->branch = $branch;

            try {
                $data = $this->sendCurlRequest($this->method, $this->url, $branch);
            } catch (\Throwable $e) {
                \Bitrix\Main\Diag\Debug::writeToFile(
                    $e->getMessage(),
                    "BayutCalls API Error [{$branch}] " . date('Y-m-d H:i:s'),
                    'bayutdubizzlepull.log'
                );
                continue;
            }

            if (empty($data) || !is_array($data)) {
                \Bitrix\Main\Diag\Debug::writeToFile(
                    $data,
                    "BayutCalls Empty/Invalid Response [{$branch}] " . date('Y-m-d H:i:s'),
                    'bayutdubizzlepull.log'
                );
                continue;
            }

            \Bitrix\Main\Diag\Debug::writeToFile(
                $data,
                "BayutCalls Response [{$branch}] " . date('Y-m-d H:i:s'),
                'bayutdubizzlepull.log'
            );

            foreach ($data as $value) {
                try {
                    $this->receiverNumber = static::extractFirstPhoneNumber($value['receiver_number'] ?? '');
                    $this->leadid         = $value['lead_id'] ?? $value['call_log_id'] ?? '';
                    $this->agentEmail     = $value['agent_details']['email'] ?? $value['agent_email'] ?? $value['agent']['email'] ?? '';
                    $this->phone          = $value['caller_number'] ?? $value['client_phone'] ?? $value['phone'] ?? '';
                    $this->name           = $value['caller_name'] ?? $value['client_name'] ?? $value['name'] ?? '';
                    $this->email          = $value['client_email'] ?? $value['email'] ?? '';

                    $cleanPhone = preg_replace('/[^0-9]/', '', (string)$this->phone);
                    $cleanEmail = trim((string)$this->email);
                    if (strlen($cleanPhone) < 7 && (empty($cleanEmail) || !str_contains($cleanEmail, '@'))) {
                        continue;
                    }

                    $this->proprefufval  = $value['listing_reference'] ?? $value['property_reference'] ?? '';
                    $this->recordingUrl  = (!empty($value['call_recordingurl']) && $value['call_recordingurl'] !== 'None')
                        ? trim((string)$value['call_recordingurl'])
                        : '';
                    $this->callStartDate = trim(($value['date'] ?? '') . ' ' . ($value['time'] ?? ''));
                    $this->callStatus    = strtolower((string)($value['call_status'] ?? ''));

                    $durationStr = (string)($value['call_connected_duration'] ?? $value['call_total_duration'] ?? '');
                    $this->callDuration = 0;
                    if (preg_match('/^(\d+):(\d+):(\d+)$/', trim($durationStr), $dm)) {
                        $this->callDuration = ((int)$dm[1] * 3600) + ((int)$dm[2] * 60) + (int)$dm[3];
                    } elseif (is_numeric($durationStr)) {
                        $this->callDuration = (int)$durationStr;
                    }

                    $commentParts = [];
                    if (!empty($value['call_status'])) {
                        $commentParts[] = 'Call Status: ' . ucfirst($value['call_status']);
                    }
                    if (!empty($value['call_total_duration'])) {
                        $commentParts[] = 'Total Duration: ' . $value['call_total_duration'];
                    }
                    if (!empty($value['call_connected_duration'])) {
                        $commentParts[] = 'Connected Duration: ' . $value['call_connected_duration'];
                    }
                    if (!empty($value['caller_number'])) {
                        $commentParts[] = 'Caller: ' . $value['caller_number'];
                    }
                    if (!empty($this->receiverNumber)) {
                        $commentParts[] = 'Receiver: ' . $this->receiverNumber;
                    }
                    if (!empty($value['proxy_number'])) {
                        $commentParts[] = 'Proxy: ' . $value['proxy_number'];
                    }
                    if (!empty($value['call_recordingurl']) && $value['call_recordingurl'] !== 'None') {
                        $commentParts[] = 'Recording: ' . $value['call_recordingurl'];
                    }
                    if (!empty($value['date']) || !empty($value['time'])) {
                        $dateTime = trim(($value['date'] ?? '') . ' ' . ($value['time'] ?? ''));
                        $commentParts[] = 'Call Time: ' . $dateTime;
                    }

                    $this->comment = implode("\n", $commentParts);
                    $this->title   = 'BayutCall_' . ($this->phone ?: ($this->name ?: 'Unknown'));
                    if (empty($this->leadid)) {
                        $this->leadid = 'bayut_phone_' . md5(($this->phone ?: '') . '|' . ($value['date'] ?? '') . '|' . ($value['time'] ?? '') . '|' . $this->proprefufval);
                    }

                    $this->createDeal('phone');
                } catch (\Throwable $e) {
                    \Bitrix\Main\Diag\Debug::writeToFile(
                        [
                            'error'     => $e->getMessage(),
                            'call_data' => $value
                        ],
                        "BayutCalls Deal Create Error [{$branch}] " . date('Y-m-d H:i:s'),
                        'bayutdubizzlepull.log'
                    );
                    continue;
                }
            }
        }
    }
}
