<?php

namespace Modules\AdminModule\Support;

class FollowupCannotTakeNowCatalog
{
    public const OTHER = 'other';

    /**
     * @return array<string, string>
     */
    public static function reasons(): array
    {
        return [
            'another_call' => 'Was on another call',
            'another_customer' => 'Was handling another customer',
            'shift_ended' => 'Shift ended / going off duty',
            'need_details' => 'Need more details before contacting',
            'waiting_provider' => 'Waiting for provider before this follow-up',
            'phone_issue' => 'Phone or network issue on our side',
            'customer_later' => 'Customer asked to call later, and I have not contacted them yet',
            self::OTHER => 'Other',
        ];
    }

    /**
     * @return list<string>
     */
    public static function presetTexts(): array
    {
        $texts = [];
        foreach (self::reasons() as $key => $label) {
            if ($key === self::OTHER) {
                continue;
            }
            $texts[] = $label;
        }

        return $texts;
    }
}
