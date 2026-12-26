<?php

/**
 * Content for the add-only services: Slab Cutting, Hamam Cleaning,
 * Electric Hamam Install, Electric Hamam Repair.
 *
 * Output shape matches MasonryContentBuilder::build().
 */
class NewServicesContentBuilder
{
    public static function build(array $service): array
    {
        $name = (string) ($service['name'] ?? 'Service');
        $profile = (string) ($service['profile'] ?? '');

        return match ($profile) {
            'slab-cutting' => self::compose($name, [
                'trade' => 'mason',
                'trade_plural' => 'masons',
                'highlights' => ['Expert Slab Cutting', 'Site Inspection First', 'Verified Masons'],
                'focus' => 'cutting openings, edges, and sections in concrete or stone slabs',
                'intro' => "Site-checked {$name} for concrete and stone slabs, with a clear quote before any cutting starts.",
                'description' => "{$name} by Panun Kaergar starts with a verified mason inspecting the slab, confirming thickness, reinforcement risk, and cutting scope, then sharing a practical plan and estimate. Final cutting work is confirmed after this visit. For booking help, call or WhatsApp Panun Kaergar support from the app or website — contact options are also available in the app profile and contact sections.",
                'steps' => [
                    ['calendar', 'Book inspection', "Share photos and measurements for {$name}."],
                    ['verified', 'Mason assigned', 'A verified Panun Kaergar mason confirms the visit.'],
                    ['location', 'On-site check', 'Slab thickness, reinforcement risk, and cutting lines are reviewed.', 'thumb'],
                    ['tools', 'Quote & plan', 'Cutting method, dust control, and estimate are explained clearly.', 'cover'],
                    ['quality', 'Next steps', 'Cutting proceeds when scope and safety plan are agreed.'],
                ],
                'ideal_for' => ['Door / window openings', 'Staircase openings', 'Pipe and duct openings', 'Slab edge trimming'],
                'included' => [
                    'On-site inspection of slab, cutting lines, and access',
                    'Practical quote after site review',
                    'Guidance on cutting method, dust, and safety',
                    'Clear next-step plan for slab cutting',
                ],
                'excluded' => [
                    'Final cutting labour beyond inspection unless agreed on site',
                    'Structural engineer approval or load calculations unless arranged separately',
                    'Debris removal and finishing repair unless agreed',
                    'Plastering, tiling, or painting after cutting',
                ],
                'notes' => [
                    'Cutting a load-bearing slab can be unsafe — the mason will advise before any work.',
                    'Inspection fee may be adjusted against the final bill if you proceed through Panun Kaergar.',
                    'Mark the cutting area and keep access clear before the visit.',
                    'Dust, noise, and water use are planned during the inspection.',
                    'For support, use call, WhatsApp, website, or the app profile/contact sections.',
                    'Notify at least 2 hours before the slot for cancellation or rescheduling where possible.',
                ],
                'faqs' => [
                    ["What is covered in {$name}?", 'The booked visit is an on-site inspection and quotation for the slab cutting job. Final cutting labour is confirmed after the survey.'],
                    ['Can any slab be cut?', 'Not always. Load-bearing slabs and heavily reinforced sections may need an engineer. The mason advises on site.'],
                    ['How do I contact Panun Kaergar?', 'Use call, WhatsApp, the website booking form, or the Panun Kaergar app — support details are available in the app profile and contact sections.'],
                    ['Is the inspection fee adjusted later?', 'It may be adjusted against your final masonry bill if you proceed with the full service through Panun Kaergar.'],
                ],
                'variant_note' => 'Inspection fee may be adjusted against your final slab cutting bill if you proceed with the full service through Panun Kaergar.',
                'variant_desc' => "Verified Panun Kaergar mason inspects the slab for {$name}, confirms practical scope, and advises the right plan and estimate.",
            ]),

            'hamam-cleaning' => self::compose($name, [
                'trade' => 'cleaning professional',
                'trade_plural' => 'cleaning professionals',
                'highlights' => ['Expert Hamam Cleaning', 'Site Inspection First', 'Verified Teams'],
                'focus' => 'hamam firebox, flues, floor, walls, and drains',
                'intro' => "Site-checked {$name} for traditional hamams, with the right cleaning plan advised on site.",
                'description' => "{$name} by Panun Kaergar starts with a verified professional inspecting the hamam — firebox, flue, floor, walls, and drainage — and advising the right cleaning plan. Final cleaning is confirmed after this visit. For booking help, call or WhatsApp Panun Kaergar support from the app or website — contact options are also available in the app profile and contact sections.",
                'steps' => [
                    ['calendar', 'Book inspection', "Share photos and details for {$name}."],
                    ['verified', 'Team assigned', 'A verified Panun Kaergar professional confirms the visit.'],
                    ['location', 'On-site check', 'Hamam condition, soot, scale, and drainage are reviewed.', 'thumb'],
                    ['sparkle', 'Cleaning plan', 'Method, effort, and estimate are explained clearly.', 'cover'],
                    ['quality', 'Next steps', 'Cleaning proceeds when scope and timing are agreed.'],
                ],
                'ideal_for' => ['Soot and ash buildup', 'Hard-water scale', 'Mould and damp walls', 'Seasonal hamam prep'],
                'included' => [
                    'On-site inspection of the hamam and cleaning scope',
                    'Practical cleaning plan and estimate',
                    'Guidance on safe cleaning and drying time',
                    'Clear next-step plan for full cleaning',
                ],
                'excluded' => [
                    'Final deep-cleaning labour beyond inspection unless agreed on site',
                    'Structural, tile, or plumbing repair (book Masonry / Plumbing)',
                    'Electric hamam or heater repair (book Electric Hamam Repair)',
                    'Disposal of large debris unless agreed',
                ],
                'notes' => [
                    'Hamam condition varies, so the cleaning plan and price are confirmed after inspection.',
                    'Let the hamam cool completely before the visit.',
                    'Keep the hamam entrance and water access clear.',
                    'Inspection fee may be adjusted against the final cleaning bill if you proceed through Panun Kaergar.',
                    'For support, use call, WhatsApp, website, or the app profile/contact sections.',
                    'Notify at least 2 hours before the slot for cancellation or rescheduling where possible.',
                ],
                'faqs' => [
                    ["What is covered in {$name}?", 'The booked visit is an on-site inspection. The cleaning plan and final price are confirmed after the check.'],
                    ['Should the hamam be hot or cold?', 'Cold. Let it cool fully so the team can inspect and work safely.'],
                    ['How do I contact Panun Kaergar?', 'Use call, WhatsApp, the website booking form, or the Panun Kaergar app — support details are available in the app profile and contact sections.'],
                    ['Is the inspection fee adjusted later?', 'It may be adjusted against your final cleaning bill if you proceed with the full service through Panun Kaergar.'],
                ],
                'variant_note' => 'Inspection fee may be adjusted against your final hamam cleaning bill if you proceed with the full service through Panun Kaergar.',
                'variant_desc' => "Verified Panun Kaergar professional inspects the hamam for {$name}, confirms practical scope, and advises the right cleaning plan on site.",
            ]),

            'electric-hamam-install' => self::compose($name, [
                'trade' => 'electrician',
                'trade_plural' => 'electricians',
                'highlights' => ['Expert Electric Hamam', 'Site Inspection First', 'Verified Electricians'],
                'focus' => 'electric heating for a hamam — floor heating, wiring, controls, and safety',
                'intro' => "Site-checked {$name} for electric hamam heating, with a safe plan and clear quote before work starts.",
                'description' => "{$name} by Panun Kaergar starts with a verified electrician inspecting the hamam space, checking load, wiring, earthing, and layout, then sharing a safe installation plan and estimate. Final installation is confirmed after this visit. For booking help, call or WhatsApp Panun Kaergar support from the app or website — contact options are also available in the app profile and contact sections.",
                'steps' => [
                    ['calendar', 'Book inspection', "Share photos and room size for {$name}."],
                    ['verified', 'Electrician assigned', 'A verified Panun Kaergar electrician confirms the visit.'],
                    ['location', 'On-site check', 'Room size, power load, earthing, and layout are reviewed.', 'thumb'],
                    ['bolt', 'Quote & plan', 'System type, wiring plan, and estimate are explained clearly.', 'cover'],
                    ['quality', 'Next steps', 'Installation proceeds when scope and materials are agreed.'],
                ],
                'ideal_for' => ['New hamam builds', 'Converting wood-fired hamams', 'Home renovations', 'Guest bathrooms'],
                'included' => [
                    'On-site inspection of the hamam space and power supply',
                    'Practical installation plan and estimate',
                    'Guidance on load, earthing, and safety',
                    'Clear next-step plan for installation',
                ],
                'excluded' => [
                    'Final installation labour beyond inspection unless agreed on site',
                    'Cost of heating elements, cables, panels, or controllers',
                    'Masonry, tiling, or waterproofing work (book Masonry)',
                    'Main supply or meter upgrades by the utility',
                ],
                'notes' => [
                    'Electric hamam systems need proper load and earthing — price is confirmed after inspection.',
                    'Floor works and tiling should be coordinated before installation.',
                    'Inspection fee may be adjusted against the final bill if you proceed through Panun Kaergar.',
                    'Materials are usually extra unless agreed on site.',
                    'For support, use call, WhatsApp, website, or the app profile/contact sections.',
                    'Notify at least 2 hours before the slot for cancellation or rescheduling where possible.',
                ],
                'faqs' => [
                    ["What is covered in {$name}?", 'The booked visit is an on-site inspection and quotation. Final installation labour is confirmed after the survey.'],
                    ['Are heating materials included?', 'No. Heating elements, cables, panels, and controllers are usually extra unless agreed.'],
                    ['How do I contact Panun Kaergar?', 'Use call, WhatsApp, the website booking form, or the Panun Kaergar app — support details are available in the app profile and contact sections.'],
                    ['Is the inspection fee adjusted later?', 'It may be adjusted against your final installation bill if you proceed with the full service through Panun Kaergar.'],
                ],
                'variant_note' => 'Inspection fee may be adjusted against your final electric hamam installation bill if you proceed with the full service through Panun Kaergar.',
                'variant_desc' => "Verified Panun Kaergar electrician inspects the site for {$name}, confirms practical scope, and advises the right plan and estimate.",
            ]),

            'electric-hamam-repair' => self::compose($name, [
                'trade' => 'electrician',
                'trade_plural' => 'electricians',
                'highlights' => ['Expert Hamam Repair', 'On-site Diagnosis', 'Verified Electricians'],
                'focus' => 'electric hamam faults — no heat, uneven heat, tripping, and control issues',
                'intro' => "Reliable {$name} after on-site diagnosis of electric hamam faults.",
                'description' => "{$name} by Panun Kaergar starts with a verified electrician inspecting the electric hamam — heating, wiring, thermostat, and protection — confirming what can be fixed, and sharing a practical repair plan and estimate. For help booking, use call, WhatsApp, website, or the app profile/contact options.",
                'steps' => [
                    ['calendar', 'Book inspection', "Share photos and fault details for {$name}."],
                    ['location', 'On-site diagnosis', 'Electrician checks heating, wiring, thermostat, and protection.', 'thumb'],
                    ['bolt', 'Quote & plan', 'Repair options and estimate are explained clearly.', 'cover'],
                    ['tools', 'Agreed repair', 'Repair proceeds when scope and parts are confirmed.'],
                    ['sparkle', 'Handover', 'System tested and care tips shared after agreed work.'],
                ],
                'ideal_for' => ['No heat', 'Uneven heating', 'Tripping breaker', 'Thermostat or control faults'],
                'included' => [
                    'On-site fault inspection and safety check',
                    'Practical repair quote after diagnosis',
                    'Guidance on repair vs replacement',
                    'Clear next-step repair plan',
                ],
                'excluded' => [
                    'Final repair labour beyond inspection unless agreed on site',
                    'Cost of heating elements, cables, thermostats, or panels',
                    'Floor breaking, tiling, or masonry repair (book Masonry)',
                    'Utility supply or meter faults',
                ],
                'notes' => [
                    'Electric hamam repairs are quoted after the fault is found on site.',
                    'Switch the hamam off and avoid use if you smell burning or see sparks.',
                    'Inspection fee may be adjusted against the final bill if you proceed through Panun Kaergar.',
                    'Faults under the floor may need tile and screed work.',
                    'For support, use call, WhatsApp, website, or the app profile/contact sections.',
                    'Notify at least 2 hours before the slot for cancellation or rescheduling where possible.',
                ],
                'faqs' => [
                    ["What is covered in {$name}?", 'After diagnosis, the electrician confirms practical repair scope and estimate. Final repair labour is agreed before work proceeds.'],
                    ['Are spare parts included?', 'Not by default. Heating elements, cables, thermostats, and panels are usually extra unless agreed.'],
                    ['How do I contact Panun Kaergar?', 'Use call, WhatsApp, the website booking form, or the Panun Kaergar app — support details are available in the app profile and contact sections.'],
                    ['Can every fault be fixed in one visit?', 'Minor fixes may be possible if parts are ready; larger faults are quoted and scheduled after inspection.'],
                ],
                'variant_note' => 'Inspection fee may be adjusted against your final electric hamam repair bill if you proceed with the full service through Panun Kaergar.',
                'variant_desc' => "Verified Panun Kaergar electrician inspects the fault for {$name}, confirms practical scope, and advises the right repair plan and estimate.",
            ]),

            default => throw new RuntimeException("Unknown content profile for service: {$name}"),
        };
    }

    public static function variantDescription(array $service): string
    {
        return self::build($service)['variant_desc'];
    }

    public static function variantNote(array $service): string
    {
        return self::build($service)['variant_note'];
    }

    private static function compose(string $name, array $p): array
    {
        $colors = ['blue', 'green', 'purple'];
        $highlights = [];
        $icons = ['tools', 'quality', 'verified'];
        foreach ($p['highlights'] as $i => $text) {
            $highlights[] = ['icon' => $icons[$i], 'text' => $text, 'color' => $colors[$i], 'sort_order' => $i];
        }

        $steps = [];
        foreach ($p['steps'] as [$icon, $title, $description]) {
            $steps[] = ['icon' => $icon, 'title' => $title, 'description' => $description];
        }
        // image marker is the 4th element when present
        foreach ($p['steps'] as $i => $row) {
            if (isset($row[3])) {
                $steps[$i]['image'] = $row[3];
            }
        }

        return [
            'short_description' => "Expert {$name} by verified Panun Kaergar {$p['trade_plural']} — book inspection first.",
            'intro' => $p['intro'],
            'description' => $p['description'],
            'card_highlights' => $highlights,
            'process_steps' => $steps,
            'perfect_for' => self::items($p['ideal_for'], ['home', 'building', 'sparkle', 'tools', 'quality', 'check'], 'text'),
            'whats_included' => self::items($p['included'], ['tools', 'check', 'quality', 'sparkle', 'verified', 'location'], 'title'),
            'good_to_know' => self::items($p['notes'], ['check', 'home', 'tools', 'quality', 'calendar', 'sparkle'], 'title'),
            'whats_not_included' => self::items($p['excluded'], ['tools', 'check', 'quality', 'sparkle', 'verified', 'location'], 'title'),
            'faqs' => $p['faqs'],
            'variant_desc' => $p['variant_desc'],
            'variant_note' => $p['variant_note'],
        ];
    }

    private static function items(array $labels, array $icons, string $field): array
    {
        $out = [];
        foreach (array_values($labels) as $i => $label) {
            $out[] = ['icon' => $icons[$i % count($icons)], $field => $label, 'sort_order' => $i];
        }

        return $out;
    }
}
