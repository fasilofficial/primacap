<?php

namespace Webmatrik\Integrations;

use \Webmatrik\Integrations\Integration;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Loader;
use \Bitrix\Main\Data\Cache;
use \Bitrix\Main\Application;

abstract class AbstractIntegration implements Integration
{
    /**
     * @var int
     */
    protected $gmt = 0;
    protected $token;
    protected $subscribed = false;
    protected $assigned;
    protected $leadiduf;
    protected $leadid;
    protected $proplinkuf;
    protected $proprefuf;
    protected $contactlinkuf;
    protected $startwf;
    protected $wfid;
    protected $ofplanApikey;
    protected $secondaryApikey;
    protected $bayutLeadOffplanKey;
    protected $bayutLeadSecondaryKey;
    protected $agentEmail;
    protected $receiverNumber;
    protected $branch;
    protected $recordingUrl = '';
    protected $callDuration = 0;
    protected $callStartDate = '';
    protected $callStatus = '';
    protected $clientnameuf;
    protected $clientphoneuf;
    protected $clientemailuf;
    protected $pfproplinkuf;
    protected $pfproprefuf;
    protected $pfcontactlinkuf;
    protected $pfagentiduf;
    protected $pfstartwf;
    protected $pfwfid;


    public function __construct()
    {
        \Bitrix\Main\Loader::includeModule('crm');
        \Bitrix\Main\Loader::includeModule('bizproc');
        $this->assigned = static::getModuleOption('main_Lead_AssignedTo', '');
        $this->leadiduf = static::getModuleOption('main_Lead_Id_UF', '');

        $this->clientnameuf = static::getModuleOption('main_Client_Name_UF', '');
        $this->clientphoneuf = static::getModuleOption('main_Client_Phone_UF', '');
        $this->clientemailuf = static::getModuleOption('main_Client_Email_UF', '');

        $this->proplinkuf = static::getModuleOption('main_Bayut_Property_Link_UF', '');
        $this->proprefuf = static::getModuleOption('main_Bayut_Property_Ref_UF', '');
        $this->contactlinkuf = static::getModuleOption('main_Bayut_Contact_Link_UF', '');
        $this->startwf = static::getModuleOption('main_Bayut_Start_Deal_WF', '');
        $this->wfid = static::getModuleOption('main_Bayut_Start_Deal_WF_ID', '');

        $this->ofplanApikey = static::getModuleOption('main_BayutDubizzle_OFFPLAN_API_KEY', '');
        $this->secondaryApikey = static::getModuleOption('main_BayutDubizzle_SECONDARY_API_KEY', '');
        $this->bayutLeadOffplanKey = static::getModuleOption('main_Bayut_Lead_OFFPLAN_API_KEY', '');
        $this->bayutLeadSecondaryKey = static::getModuleOption('main_Bayut_Lead_SECONDARY_API_KEY', '');

        $this->pfproplinkuf = static::getModuleOption('main_Pf_Property_Link_UF', '');
        $this->pfproprefuf = static::getModuleOption('main_Pf_Property_Ref_UF', '');
        $this->pfcontactlinkuf = static::getModuleOption('main_Pf_Contact_Link_UF', '');
        $this->pfagentiduf = static::getModuleOption('main_Pf_Agent_Id_UF', '');
        $this->pfstartwf = static::getModuleOption('main_Pf_Start_Deal_WF', '');
        $this->pfwfid = static::getModuleOption('main_Pf_Start_Deal_WF_ID', '');
    }

    protected function isSubscribed()
    {
        $this->subscribed = true;
    }

    /**
     * @param $dateStr
     * @return null
     */
    protected function getDateFromString($dateStr)
    {
        if (empty($dateStr)) {
            return null;
        }
        $dateArr = explode('.', $dateStr);

        $tmstmp = strtotime($dateArr[0]);
        if ($this->gmt > 0) {
            $tmstmp += 3600 * $this->gmt;
        }

        $date = \Bitrix\Main\Type\DateTime::createFromTimestamp($tmstmp);
        $this->isWinter($date);

        return $date;
    }

    /**
     * Check if a deal with the given lead ID already exists in Bitrix.
     */
    protected function dealExistsForLeadId(string $leadId): bool
    {
        if (empty($this->leadiduf) || empty($leadId)) {
            return false;
        }

        $existing = \CCrmDeal::GetListEx(
            ['ID' => 'ASC'],
            [
                $this->leadiduf => $leadId,
                'CHECK_PERMISSIONS' => 'N'
            ],
            false,
            ['nTopCount' => 1],
            ['ID']
        );

        return (bool) $existing->Fetch();
    }

    /**
     * @return void
     */
    public function createLead()
    {
        $oLead = new \CCrmLead(false);
        $arFields = array(
            "TITLE" => $this->title,
            "SOURCE_ID" => $this->source,
            "NAME" => $this->name,
            "STATUS_ID" => 'NEW',
            'ASSIGNED_BY_ID' => $this->assigned,
            $this->proplinkuf => $this->proplinkufval,
            $this->proprefuf => $this->proprefufval,
            $this->contactlinkuf => $this->contactlinkval,
            "FM" => array(
                'PHONE' => array(
                    'n0' => array(
                        'VALUE' => $this->phone,
                        'VALUE_TYPE' => 'WORK'
                    )
                ),
            ),
        );

        $newlead_id = $oLead->Add($arFields, true);
        if ($newlead_id > 0) {
            echo $newlead_id;
        }
    }

    public static function extractFirstPhoneNumber(?string $phone): string
    {
        if (empty($phone)) {
            return '';
        }

        $phone = trim($phone);
        if (str_contains($phone, ',')) {
            $parts = explode(',', $phone);
            $phone = trim($parts[0]);
        }

        return $phone;
    }

    protected function isIgnoredUserLogin(string $login): bool
    {
        return str_starts_with(strtolower(trim($login)), 'imconnector');
    }

    public function findBitrixUserByEmail(string $email): int
    {
        $email = trim(strtolower($email));
        if (empty($email) || !str_contains($email, '@')) {
            return 0;
        }

        try {
            $users = \Bitrix\Main\UserTable::getList([
                'select' => ['ID', 'LOGIN'],
                'filter' => [
                    '=ACTIVE' => 'Y',
                    '=EMAIL'  => $email,
                ],
                'limit' => 5,
            ])->fetchAll();

            foreach ($users as $u) {
                if ($this->isIgnoredUserLogin((string)($u['LOGIN'] ?? ''))) {
                    continue;
                }
                if (!empty($u['ID'])) {
                    return (int)$u['ID'];
                }
            }
        } catch (\Throwable $e) {
            \Bitrix\Main\Diag\Debug::writeToFile(
                ['email' => $email, 'error' => $e->getMessage()],
                'findBitrixUserByEmail Error ' . date('Y-m-d H:i:s'),
                'bayutdubizzlepull.log'
            );
        }

        return 0;
    }

    public function findBitrixUserByPhone(string $phone): int
    {
        $rawPhone = static::extractFirstPhoneNumber($phone);
        $cleanDigits = preg_replace('/[^0-9]/', '', $rawPhone);
        if (empty($cleanDigits) || strlen($cleanDigits) < 7) {
            return 0;
        }

        $searchSnippet = strlen($cleanDigits) >= 9 ? substr($cleanDigits, -9) : $cleanDigits;

        try {
            $users = \Bitrix\Main\UserTable::getList([
                'select' => ['ID', 'LOGIN', 'WORK_PHONE', 'PERSONAL_MOBILE', 'PERSONAL_PHONE'],
                'filter' => [
                    '=ACTIVE' => 'Y',
                    [
                        'LOGIC' => 'OR',
                        ['!=WORK_PHONE' => false],
                        ['!=PERSONAL_MOBILE' => false],
                        ['!=PERSONAL_PHONE' => false],
                    ],
                ],
            ])->fetchAll();

            foreach ($users as $u) {
                if ($this->isIgnoredUserLogin((string)($u['LOGIN'] ?? ''))) {
                    continue;
                }

                $workDigits     = preg_replace('/[^0-9]/', '', (string)($u['WORK_PHONE'] ?? ''));
                $mobileDigits   = preg_replace('/[^0-9]/', '', (string)($u['PERSONAL_MOBILE'] ?? ''));
                $personalDigits = preg_replace('/[^0-9]/', '', (string)($u['PERSONAL_PHONE'] ?? ''));

                foreach (array_filter([$workDigits, $mobileDigits, $personalDigits]) as $userDigits) {
                    if (
                        $userDigits === $cleanDigits ||
                        (strlen($userDigits) >= 9 && substr($userDigits, -9) === $searchSnippet)
                    ) {
                        return (int)$u['ID'];
                    }
                }
            }
        } catch (\Throwable $e) {
            \Bitrix\Main\Diag\Debug::writeToFile(
                ['phone' => $phone, 'error' => $e->getMessage()],
                'findBitrixUserByPhone Error ' . date('Y-m-d H:i:s'),
                'bayutdubizzlepull.log'
            );
        }

        return 0;
    }

    public function findBitrixUserByListingReference(string $reference): int
    {
        $reference = trim($reference);
        if (empty($reference)) {
            return 0;
        }

        try {
            if (\Bitrix\Main\Loader::includeModule('crm')) {
                $factory = \Bitrix\Crm\Service\Container::getInstance()->getFactory(1036);
                if ($factory) {
                    $items = $factory->getItems([
                        'select' => ['ID', 'ASSIGNED_BY_ID'],
                        'filter' => [
                            'LOGIC' => 'OR',
                            ['=UF_CRM_5_1752571265' => $reference],
                            ['=UF_CRM_5_1752571265' => strtoupper($reference)],
                            ['=UF_CRM_5_1752571265' => strtolower($reference)],
                        ],
                        'limit' => 1,
                    ]);
                    if (!empty($items)) {
                        $item = current($items);
                        $assignedId = (int)$item->getAssignedById();
                        if ($assignedId > 0) {
                            return $assignedId;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            \Bitrix\Main\Diag\Debug::writeToFile(
                ['reference' => $reference, 'error' => $e->getMessage()],
                'findBitrixUserByListingReference Error ' . date('Y-m-d H:i:s'),
                'bayutdubizzlepull.log'
            );
        }

        return 0;
    }

    protected function resolveAssignedUserId(): int
    {
        if (!empty($this->agentEmail)) {
            $id = $this->findBitrixUserByEmail((string)$this->agentEmail);
            if ($id > 0) {
                return $id;
            }
        }

        if (!empty($this->receiverNumber)) {
            $id = $this->findBitrixUserByPhone((string)$this->receiverNumber);
            if ($id > 0) {
                return $id;
            }
        }

        $ref = trim((string)($this->proprefufval ?: $this->pfproprefufval));
        if (!empty($ref)) {
            $id = $this->findBitrixUserByListingReference($ref);
            if ($id > 0) {
                return $id;
            }
        }

        return !empty($this->assigned) ? (int)$this->assigned : 1;
    }

    public function createDeal(string $type = 'WA')
    {
        static $processedLeadIds = [];

        // Skip if deal already exists for this lead ID (in current run or in CRM)
        if (!empty($this->leadid)) {
            if (isset($processedLeadIds[$this->leadid]) || $this->dealExistsForLeadId($this->leadid)) {
                return;
            }
            $processedLeadIds[$this->leadid] = true;
        }

        // Determine contact search method and workflow to use
        $isPf = in_array($type, ['pf_email', 'pf_phone', 'WA']);
        $assignedId = $isPf ? 1 : $this->resolveAssignedUserId();

        if (in_array($type, ['WA', 'pf_phone', 'phone', 'whatsapp'])) {
            $search = 'phone';
        } else {
            $search = 'email';
        }

        if ($contacts = $this->returnContact($search)) {
            $targetcontact = $contacts[0]['ID'];
        } else {
            $targetcontact = $this->addContact($search);
        }

        // Build entity fields based on type
        $baseFields = [
            'TITLE'          => $this->title,
            'STAGE_ID'       => "C2:NEW",
            'CATEGORY_ID'    => 2,
            'CLOSED'         => 'N',
            'TYPE_ID'        => 'SALE',
            'OPENED'         => 'Y',
            'ASSIGNED_BY_ID' => $assignedId,
            'SOURCE_ID'      => $this->source,
            $this->leadiduf  => $this->leadid,
        ];
        if (!empty($targetcontact)) {
            $baseFields['CONTACT_ID'] = $targetcontact;
            $baseFields['CONTACT_IDS'] = [$targetcontact];
        }

        if ($type === 'WA') {
            $entityFields = array_merge($baseFields, [
                $this->proplinkuf      => $this->proplinkufval,
                $this->proprefuf       => $this->proprefufval,
                $this->contactlinkuf   => $this->contactlinkval,
                $this->pfproplinkuf    => $this->pfproplinkufval,
                $this->pfproprefuf     => $this->pfproprefufval,
                $this->pfcontactlinkuf => $this->pfcontactlinkval,
                $this->pfagentiduf     => $this->pfagentidufval,
                $this->clientnameuf    => $this->name,
                $this->clientphoneuf   => $this->phone,
                $this->clientemailuf   => $this->email,
            ]);
        } elseif ($type === 'pf_email') {
            $entityFields = array_merge($baseFields, [
                $this->pfproprefuf     => $this->pfproprefufval,
                $this->pfproplinkuf    => $this->pfproplinkufval,
                $this->pfcontactlinkuf => $this->pfcontactlinkval,
                $this->pfagentiduf     => $this->pfagentidufval,
                $this->clientnameuf    => $this->name,
                $this->clientphoneuf   => $this->phone,
                $this->clientemailuf   => $this->email,
            ]);
        } elseif ($type === 'pf_phone') {
            $entityFields = array_merge($baseFields, [
                $this->pfproprefuf     => $this->pfproprefufval,
                $this->pfproplinkuf    => $this->pfproplinkufval,
                $this->pfcontactlinkuf => $this->pfcontactlinkval,
                $this->pfagentiduf     => $this->pfagentidufval,
                $this->clientnameuf    => $this->name,
                $this->clientphoneuf   => $this->phone,
                $this->clientemailuf   => $this->email,
                'COMMENTS'             => $this->commentsval,
            ]);
        } elseif ($type === 'email') {
            // Bayut email
            $bayutFields = [
                $this->proprefuf => $this->proprefufval,
                'COMMENTS'       => $this->comment,
            ];
            if (!empty($this->proplinkuf) && !empty($this->proplinkufval)) {
                $bayutFields[$this->proplinkuf] = $this->proplinkufval;
            }
            if (!empty($this->clientnameuf) && !empty($this->name)) {
                $bayutFields[$this->clientnameuf] = $this->name;
            }
            if (!empty($this->clientphoneuf) && !empty($this->phone)) {
                $bayutFields[$this->clientphoneuf] = $this->phone;
            }
            if (!empty($this->clientemailuf) && !empty($this->email)) {
                $bayutFields[$this->clientemailuf] = $this->email;
            }
            unset($bayutFields['']);
            $entityFields = array_merge($baseFields, $bayutFields);
        } elseif ($type === 'phone') {
            // Bayut phone
            $bayutFields = [
                $this->proprefuf => $this->proprefufval,
            ];
            if (!empty($this->clientnameuf) && !empty($this->name)) {
                $bayutFields[$this->clientnameuf] = $this->name;
            }
            if (!empty($this->clientphoneuf) && !empty($this->phone)) {
                $bayutFields[$this->clientphoneuf] = $this->phone;
            }
            if (!empty($this->clientemailuf) && !empty($this->email)) {
                $bayutFields[$this->clientemailuf] = $this->email;
            }
            if (!empty($this->comment)) {
                $bayutFields['COMMENTS'] = $this->comment;
            }
            unset($bayutFields['']);
            $entityFields = array_merge($baseFields, $bayutFields);
        } elseif ($type === 'whatsapp') {
            // Bayut WhatsApp
            $bayutFields = [
                $this->proprefuf => $this->proprefufval,
            ];
            if (!empty($this->proplinkuf) && !empty($this->proplinkufval)) {
                $bayutFields[$this->proplinkuf] = $this->proplinkufval;
            }
            if (!empty($this->contactlinkuf) && !empty($this->contactlinkval)) {
                $bayutFields[$this->contactlinkuf] = $this->contactlinkval;
            }
            if (!empty($this->clientnameuf) && !empty($this->name)) {
                $bayutFields[$this->clientnameuf] = $this->name;
            }
            if (!empty($this->clientphoneuf) && !empty($this->phone)) {
                $bayutFields[$this->clientphoneuf] = $this->phone;
            }
            if (!empty($this->clientemailuf) && !empty($this->email)) {
                $bayutFields[$this->clientemailuf] = $this->email;
            }
            if (!empty($this->comment)) {
                $bayutFields['COMMENTS'] = $this->comment;
            }
            unset($bayutFields['']);
            $entityFields = array_merge($baseFields, $bayutFields);
        }

        $entityObject = new \CCrmDeal(false);
        $entityId = $entityObject->Add($entityFields);

        if ($entityId) {
            // Start workflow — PF types use pfstartwf/pfwfid, Bayut types use startwf/wfid
            if ($isPf) {
                if ($this->pfstartwf == 'Y' && $this->pfwfid) {
                    $deal = 'DEAL_' . $entityId;
                    $arWorkflowParameters = [];
                    $arErrorsTmp = [];
                    \CBPDocument::StartWorkflow(
                        $this->pfwfid,
                        ["crm", "CCrmDocumentDeal", $deal],
                        $arWorkflowParameters,
                        $arErrorsTmp
                    );
                }
            } else {
                if ($this->startwf == 'Y' && $this->wfid) {
                    $deal = 'DEAL_' . $entityId;
                    $arWorkflowParameters = [];
                    $arErrorsTmp = [];
                    \CBPDocument::StartWorkflow(
                        $this->wfid,
                        ["crm", "CCrmDocumentDeal", $deal],
                        $arWorkflowParameters,
                        $arErrorsTmp
                    );
                }
            }

            // Add comment for non-WA types
            if ($type !== 'WA' && $this->comment) {
                \Bitrix\Crm\Timeline\CommentEntry::create([
                    'TEXT'     => $this->comment,
                    'SETTINGS' => ['HAS_FILES' => 'N'],
                    'AUTHOR_ID' => 1,
                    'BINDINGS' => [['ENTITY_TYPE_ID' => \CCrmOwnerType::Deal, 'ENTITY_ID' => $entityId]]
                ]);
            }

            // Register, finish, and attach call recording to Deal timeline
            if ($type === 'phone' && !empty($this->recordingUrl)) {
                $this->registerAndAttachCallRecording((int)$entityId, (int)$assignedId);
            }
        } else {
            \Bitrix\Main\Diag\Debug::writeToFile(
                ['error' => $entityObject->LAST_ERROR, 'fields' => $entityFields],
                'Deal Create Error ' . date('Y-m-d H:i:s'),
                'bayutdubizzlepull.log'
            );
            print_r($entityObject->LAST_ERROR);
        }
    }

    protected function returnContact($type)
    {
        $searchCondition = '%VALUE';
        if ($type == 'phone') {
            $arFilter = array(
                'FM' => array(
                    array(
                        'TYPE_ID'        => 'phone',
                        $searchCondition => $this->phone
                    )
                ),
                'CHECK_PERMISSIONS' => 'N'
            );
        } else {
            $arFilter = array(
                'FM' => array(
                    array(
                        'TYPE_ID'        => 'email',
                        $searchCondition => $this->email
                    )
                ),
                'CHECK_PERMISSIONS' => 'N'
            );
        }

        $obCompany = \CCrmContact::GetListEx(
            array('ID' => 'ASC'),
            $arFilter,
            false,
            false,
            array('ID')
        );
        $arResult = [];
        while ($arCompany = $obCompany->Fetch()) {
            $arResult[] = $arCompany;
        }
        return $arResult;
    }

    protected function addContact($type)
    {
        $contactName = trim((string)$this->name);
        if (empty($contactName) || $contactName === '.') {
            $contactName = !empty($this->phone) ? 'Bayut Client (' . $this->phone . ')' : 'Bayut Client';
        }

        $fm = [];
        if (!empty($this->phone)) {
            $fm["PHONE"] = [
                "n0" => [
                    "VALUE"      => trim((string)$this->phone),
                    "VALUE_TYPE" => "WORK",
                ]
            ];
        }
        if ($type == 'email' && !empty($this->email)) {
            $fm["EMAIL"] = [
                "n0" => [
                    "VALUE"      => trim((string)$this->email),
                    "VALUE_TYPE" => "WORK",
                ]
            ];
        }

        $contactFields = [
            'NAME'           => $contactName,
            "FM"             => $fm,
            "OPENED"         => "Y",
            "ASSIGNED_BY_ID" => $this->resolveAssignedUserId(),
            "SOURCE_ID"      => $this->source
        ];
        $contactEntity = new \CCrmContact(false);
        $contactId = $contactEntity->Add($contactFields, true, [
            'DISABLE_USER_FIELD_CHECK'          => true,
            'DISABLE_REQUIRED_USER_FIELD_CHECK' => true,
            'CHECK_PERMISSIONS'                 => 'N',
        ]);

        if (!$contactId) {
            \Bitrix\Main\Diag\Debug::writeToFile(
                ['error' => $contactEntity->LAST_ERROR, 'fields' => $contactFields],
                'Contact Create Error ' . date('Y-m-d H:i:s'),
                'bayutdubizzlepull.log'
            );
            return false;
        }

        return (int)$contactId;
    }

    /**
     * Register an external call on the Deal, finish it, and attach the recording URL to the timeline.
     */
    protected function registerAndAttachCallRecording(int $dealId, int $assignedId): void
    {
        try {
            if (!\Bitrix\Main\Loader::includeModule('voximplant')) {
                return;
            }

            $callUserId = $assignedId > 0 ? $assignedId : 1;
            $userRow = \Bitrix\Main\UserTable::getRow([
                'select' => ['ID'],
                'filter' => ['=ID' => $callUserId, '=ACTIVE' => 'Y', '=IS_REAL_USER' => 'Y'],
            ]);
            if (!$userRow) {
                $callUserId = 1;
            }

            $startDateObj = !empty($this->callStartDate)
                ? \Bitrix\Main\Type\DateTime::createFromPhp(new \DateTime($this->callStartDate))
                : new \Bitrix\Main\Type\DateTime();

            $registerFields = [
                'USER_ID'         => $callUserId,
                'PHONE_NUMBER'    => (string)$this->phone,
                'LINE_NUMBER'     => (string)$this->receiverNumber,
                'TYPE'            => 2, // Incoming call
                'CALL_START_DATE' => $startDateObj,
                'CRM_CREATE'      => 0,
                'CRM_ENTITY_TYPE' => 'DEAL',
                'CRM_ENTITY_ID'   => $dealId,
                'SHOW'            => 0,
                'REST_APP_ID'     => 'webmatrik.integrations',
            ];
            if (!empty($this->leadid)) {
                $registerFields['EXTERNAL_CALL_ID'] = (string)$this->leadid;
            }

            $regRes = \Bitrix\Voximplant\Rest\Helper::registerExternalCall($registerFields);
            if (!$regRes->isSuccess()) {
                \Bitrix\Main\Diag\Debug::writeToFile(
                    ['dealId' => $dealId, 'errors' => $regRes->getErrorMessages()],
                    'Telephony registerExternalCall Error ' . date('Y-m-d H:i:s'),
                    'bayutdubizzlepull.log'
                );
                return;
            }

            $regData = $regRes->getData();
            $callId = $regData['CALL_ID'] ?? '';
            if (empty($callId)) {
                return;
            }

            $statusCode = ($this->callStatus === 'connected' || $this->callDuration > 0) ? '200' : '304';
            $finishRes = \Bitrix\Voximplant\Rest\Helper::finishExternalCall([
                'CALL_ID'     => $callId,
                'USER_ID'     => $callUserId,
                'DURATION'    => (int)$this->callDuration,
                'STATUS_CODE' => $statusCode,
            ]);

            if (!$finishRes->isSuccess()) {
                \Bitrix\Main\Diag\Debug::writeToFile(
                    ['dealId' => $dealId, 'callId' => $callId, 'errors' => $finishRes->getErrorMessages()],
                    'Telephony finishExternalCall Error ' . date('Y-m-d H:i:s'),
                    'bayutdubizzlepull.log'
                );
                return;
            }

            $attachRes = \Bitrix\Voximplant\Rest\Helper::attachRecordWithUrl(
                $callId,
                $this->recordingUrl,
                'bayut_call_' . $dealId . '.mp3'
            );

            if (!$attachRes->isSuccess()) {
                \Bitrix\Main\Diag\Debug::writeToFile(
                    ['dealId' => $dealId, 'callId' => $callId, 'url' => $this->recordingUrl, 'errors' => $attachRes->getErrorMessages()],
                    'Telephony attachRecordWithUrl Error ' . date('Y-m-d H:i:s'),
                    'bayutdubizzlepull.log'
                );
            } else {
                \Bitrix\Main\Diag\Debug::writeToFile(
                    ['dealId' => $dealId, 'callId' => $callId],
                    'Telephony Call Recording Attached ' . date('Y-m-d H:i:s'),
                    'bayutdubizzlepull.log'
                );
            }
        } catch (\Throwable $e) {
            \Bitrix\Main\Diag\Debug::writeToFile(
                ['dealId' => $dealId, 'error' => $e->getMessage()],
                'Telephony Exception ' . date('Y-m-d H:i:s'),
                'bayutdubizzlepull.log'
            );
        }
    }

    /**
     * @param $yourdate
     * @return void
     */
    protected function isWinter(\Bitrix\Main\Type\DateTime $yourdate)
    {
        $day   = $yourdate->format('d');
        $month = $yourdate->format('m');
        $year  = $yourdate->format('Y');

        $cy = date("Y");

        $winter = false;

        if (($day >= 25 && $month >= 10 && $year == $cy) || ($day <= 29 && $month <= 3 && $year < $cy)) {
            $winter = true;
        }

        if ($winter) {
            $yourdate->modify("-1 hour");
        }
    }

    protected function getApiKey($branch)
    {
        switch ($branch) {
            case 'offplan':
                return $this->bayutLeadOffplanKey ?: $this->ofplanApikey;
            case 'secondary':
                return $this->bayutLeadSecondaryKey ?: $this->secondaryApikey;
            default:
                return $this->bayutLeadSecondaryKey ?: $this->bayutLeadOffplanKey;
        }
    }
    /**
     * @param $type
     * @param $url
     * @param string $branch
     * @param array $extraParams
     * @return array|null
     */
    protected function sendCurlRequest($type, $url, string $branch = 'offplan', array $extraParams = [])
    {
        try {
            $date = date('Y-m-d H:i:s', strtotime('-24 hours'));

            $url = $url . '?type=' . urlencode($type) . '&timestamp=' . urlencode($date);
            foreach ($extraParams as $key => $val) {
                $url .= '&' . urlencode($key) . '=' . urlencode((string)$val);
            }

            $apiKey = $this->getApiKey($branch);

            $curl = curl_init();
            $options = [
                CURLOPT_URL            => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_ENCODING       => "",
                CURLOPT_MAXREDIRS      => 10,
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
                CURLOPT_CUSTOMREQUEST  => 'GET',
                CURLOPT_HTTPHEADER     => [
                    "Authorization: Bearer " . $apiKey,
                ],
            ];

            curl_setopt_array($curl, $options);

            $rawResponse = curl_exec($curl);
            $curlErr     = curl_error($curl);
            $httpCode    = curl_getinfo($curl, CURLINFO_HTTP_CODE);

            curl_close($curl);

            if ($curlErr) {
                \Bitrix\Main\Diag\Debug::writeToFile(
                    ['url' => $url, 'error' => $curlErr],
                    'BayutCurl Error ' . date('Y-m-d H:i:s'),
                    'bayutdubizzlepull.log'
                );
                return null;
            }

            if ($httpCode !== 200) {
                \Bitrix\Main\Diag\Debug::writeToFile(
                    ['url' => $url, 'http_code' => $httpCode, 'response' => $rawResponse],
                    'BayutCurl HTTP Error ' . date('Y-m-d H:i:s'),
                    'bayutdubizzlepull.log'
                );
            }

            $response = json_decode($rawResponse, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                \Bitrix\Main\Diag\Debug::writeToFile(
                    ['url' => $url, 'rawResponse' => $rawResponse, 'json_error' => json_last_error_msg()],
                    'BayutCurl JSON Decode Error ' . date('Y-m-d H:i:s'),
                    'bayutdubizzlepull.log'
                );
                return null;
            }

            \Bitrix\Main\Diag\Debug::writeToFile(
                ['requested_url' => $url, 'response' => $response],
                'Bayut Debug ' . date('Y-m-d H:i:s'),
                'bayutdubizzlepull.log'
            );

            return $response;
        } catch (\Throwable $e) {
            \Bitrix\Main\Diag\Debug::writeToFile(
                ['url' => $url, 'error' => $e->getMessage()],
                'BayutCurl Exception ' . date('Y-m-d H:i:s'),
                'bayutdubizzlepull.log'
            );
            return null;
        }
    }

    /**
     * @param $data
     * @param $sHeader
     * @param $sFilePath
     * @return void
     */
    public static function dump($data, $sHeader = null, $sFilePath = "__mylog_integrations.log")
    {
        $sHeader = ($sHeader != null ? $sHeader . '   ' : '') . date('l jS \of F Y h:i:s A');
        \Bitrix\Main\Diag\Debug::dumpToFile($data, $sHeader, $sFilePath);
    }

    /**
     * @return string
     */
    protected static function translateToEnglish($str)
    {
        $tr = array(
            "А" => "A",
            "Б" => "B",
            "В" => "V",
            "Г" => "G",
            "Д" => "D",
            "Е" => "E",
            "Ж" => "J",
            "З" => "Z",
            "И" => "I",
            "Й" => "Y",
            "К" => "K",
            "Л" => "L",
            "М" => "M",
            "Н" => "N",
            "О" => "O",
            "П" => "P",
            "Р" => "R",
            "С" => "S",
            "Т" => "T",
            "У" => "U",
            "Ф" => "F",
            "Х" => "H",
            "Ц" => "TS",
            "Ч" => "CH",
            "Ш" => "SH",
            "Щ" => "SCH",
            "Ъ" => "",
            "Ы" => "YI",
            "Ь" => "",
            "Э" => "E",
            "Ю" => "YU",
            "Я" => "YA",
            "а" => "a",
            "б" => "b",
            "в" => "v",
            "г" => "g",
            "д" => "d",
            "е" => "e",
            "ж" => "j",
            "з" => "z",
            "и" => "i",
            "й" => "y",
            "к" => "k",
            "л" => "l",
            "м" => "m",
            "н" => "n",
            "о" => "o",
            "п" => "p",
            "р" => "r",
            "с" => "s",
            "т" => "t",
            "у" => "u",
            "ф" => "f",
            "х" => "h",
            "ц" => "ts",
            "ч" => "ch",
            "ш" => "sh",
            "щ" => "sch",
            "ъ" => "y",
            "ы" => "yi",
            "ь" => "",
            "э" => "e",
            "ю" => "yu",
            "я" => "ya",
            "Ё" => "E",
            "Є" => "E",
            "Ї" => "YI",
            "ё" => "e",
            "є" => "e",
            "ї" => "yi",
            " " => "_",
            "/" => "_"
        );
        if (preg_match('/[^A-Za-z0-9_\-]/', $str)) {
            $str = strtr($str, $tr);
            $str = preg_replace('/[^A-Za-z0-9_\-.]/', '', $str);
        }
        return $str;
    }

    /**
     * @return string
     */
    protected static function getModuleId()
    {
        return 'webmatrik.integrations';
    }

    /**
     * @param $optionName
     * @param $default
     * @return mixed
     */
    public static function getModuleOption($optionName, $default = null)
    {
        return Option::get(static::getModuleId(), $optionName);
    }

    /**
     * @param $optionName
     * @param $optionValue
     * @return mixed
     */
    public static function setModuleOption($optionName, $optionValue)
    {
        return Option::set(static::getModuleId(), $optionName, $optionValue);
    }
}
