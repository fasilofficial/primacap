<?php

namespace Webmatrik\Integrations;

class Agent
{
    public static function fetchLeads()
    {
        return self::fetchBayutAllLeads();
    }

    public static function fetchBayutAllLeads()
    {
        self::fetchBayutEmailLeads();
        self::fetchBayutCallLeads();
        self::fetchBayutWhatsappLeads();

        return '\\' . __METHOD__ . '();';
    }

    public static function fetchBayutEmailLeads()
    {
        try {
            $obj = new BayutEmail();
            $obj->fetchEmailLeads();
        } catch (\Throwable $e) {
            \Bitrix\Main\Diag\Debug::writeToFile(
                $e->getMessage(),
                'BayutEmail Error ' . date('Y-m-d H:i:s'),
                'bayutdubizzlepull.log'
            );
        }

        return '\\' . __METHOD__ . '();';
    }

    public static function fetchBayutCallLeads()
    {
        try {
            $obj = new BayutCalls();
            $obj->fetchPhoneLeads();
        } catch (\Throwable $e) {
            \Bitrix\Main\Diag\Debug::writeToFile(
                $e->getMessage(),
                'BayutCalls Error ' . date('Y-m-d H:i:s'),
                'bayutdubizzlepull.log'
            );
        }

        return '\\' . __METHOD__ . '();';
    }

    public static function fetchBayutWhatsappLeads()
    {
        try {
            $obj = new BayutWhatsapp();
            $obj->fetchWhatsappLeads();
        } catch (\Throwable $e) {
            \Bitrix\Main\Diag\Debug::writeToFile(
                $e->getMessage(),
                'BayutWhatsapp Error ' . date('Y-m-d H:i:s'),
                'bayutdubizzlepull.log'
            );
        }

        return '\\' . __METHOD__ . '();';
    }

    public static function makeBayutXML()
    {
        $feed = new FeedBayut();

        $feed->makeNewFeed();

        return '\\' . __METHOD__ . '();';
    }

    public static function syncBayutLocations()
    {
        $obj = new FeedBayut();
        $obj->syncLocations();

        return '\\' . __METHOD__ . '();';
    }

    public static function syncBayutUsers()
    {
        $offplan = new FeedBayut(true);
        $offplan->getBayutUsers();

        $secondary = new FeedBayut(false);
        $secondary->getBayutUsers();

        return '\\' . __METHOD__ . '();';
    }

    public static function syncPfLocations()
    {
        $obj = new FeedPf();
        $obj->syncLocations();

        return '\\' . __METHOD__ . '();';
    }

    public static function setInactivePfLocationsToNo()
    {
        FeedPf::setAllInactiveLocationsToNo();

        return '\\' . __METHOD__ . '();';
    }

    public static function syncPfUsers()
    {
        $offplan = new FeedPf(true, true);
        $offplan->getPfUsers();

        $secondary = new FeedPf(true, false);
        $secondary->getPfUsers();

        return '\\' . __METHOD__ . '();';
    }

    public static function fetchPfEmailLeads()
    {
        try {
            $obj = new PfEmail();
            $obj->fetchLeads();
        } catch (\Throwable $e) {
            \Bitrix\Main\Diag\Debug::writeToFile(
                $e->getMessage(),
                'PfEmail Error ' . date('Y-m-d H:i:s'),
                'pf_email_leads.log'
            );
        }

        return '\\' . __METHOD__ . '();';
    }

    public static function fetchPfCallLeads()
    {
        try {
            $obj = new PfCall();
            $obj->fetchLeads();
        } catch (\Throwable $e) {
            \Bitrix\Main\Diag\Debug::writeToFile(
                $e->getMessage(),
                'PfCall Error ' . date('Y-m-d H:i:s'),
                'pf_call_leads.log'
            );
        }

        return '\\' . __METHOD__ . '();';
    }

    public static function fetchPfWhatsappLeads()
    {
        try {
            $obj = new PfWhatsapp();
            $obj->fetchLeads();
        } catch (\Throwable $e) {
            \Bitrix\Main\Diag\Debug::writeToFile(
                $e->getMessage(),
                'PfWhatsapp Error ' . date('Y-m-d H:i:s'),
                'pf_whatsapp_leads.log'
            );
        }

        return '\\' . __METHOD__ . '();';
    }
}
