<?php

namespace App\Services;

use App\Models\CrowDeskSetting;

class CrowDeskConfig
{
    public function get(string $key): mixed
    {
        $setting = CrowDeskSetting::current();
        $saved = $setting?->{$key};
        $fallbackKey = $key === 'api_token' ? 'token' : $key;

        return filled($saved) ? $saved : config("services.crowdesk.{$fallbackKey}");
    }
}
