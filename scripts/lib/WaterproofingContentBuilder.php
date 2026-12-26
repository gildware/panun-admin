<?php

/**
 * Content for Waterproofing Services. Inspection-first, quote after visit.
 */
class WaterproofingContentBuilder
{
    public static function build(array $service): array
    {
        $name = (string) ($service['name'] ?? 'Waterproofing Service');
        $profile = (string) ($service['profile'] ?? '');

        return match ($profile) {
            'terrace-waterproofing' => self::compose($name, [
                'focus' => 'terrace slabs, parapets, drain edges, and rain or snow leak points',
                'intro' => "Site-checked {$name} for Kashmir terraces, with a clear quote before coating work starts.",
                'description' => "{$name} by Panun Kaergar starts with a verified waterproofing professional inspecting the terrace slab, parapet joints, drain outlets, and leak marks below, then sharing a practical system and estimate. Final waterproofing labour is confirmed after this visit. For booking help, call or WhatsApp Panun Kaergar support from the app or website.",
                'ideal_for' => ['Terrace rain leaks', 'Snow-melt seepage', 'Parapet and drain edges', 'New terrace waterproofing'],
                'included' => [
                    'On-site inspection of terrace, parapet, and drain points',
                    'Practical quote after site review',
                    'Guidance on coating or membrane and drying time',
                    'Clear next-step plan for terrace waterproofing',
                ],
                'excluded' => [
                    'Final waterproofing labour beyond inspection unless agreed on site',
                    'Cost of coatings, membranes, primers, or cement',
                    'Tile, screed, or masonry rebuild (book Masonry)',
                    'Wooden roof or sheet repair (book Carpentry)',
                ],
                'notes' => [
                    'Terrace area, cracks, and access change the quote — price is confirmed after inspection.',
                    'Keep the terrace clear and share photos of ceiling stains below if you can.',
                    'Inspection fee may be adjusted against the final bill if you proceed through Panun Kaergar.',
                    'Materials are usually extra unless agreed on site.',
                    'For support, use call, WhatsApp, website, or the app profile/contact sections.',
                    'Notify at least 2 hours before the slot for cancellation or rescheduling where possible.',
                ],
                'faqs' => [
                    ["What is covered in {$name}?", 'The booked visit is an on-site inspection and quotation. Final terrace waterproofing labour is confirmed after the survey.'],
                    ['Are waterproofing materials included?', 'No. Coatings, membranes, primers, and cement are usually extra unless agreed.'],
                    ['How do I contact Panun Kaergar?', 'Use call, WhatsApp, the website booking form, or the Panun Kaergar app.'],
                    ['Is the inspection fee adjusted later?', 'It may be adjusted against your final waterproofing bill if you proceed through Panun Kaergar.'],
                ],
            ]),
            'balcony-waterproofing' => self::compose($name, [
                'focus' => 'balcony slabs, railing joints, drip edges, and wall junctions',
                'intro' => "Site-checked {$name} for balcony leaks, with a clear quote before work starts.",
                'description' => "{$name} by Panun Kaergar starts with a verified waterproofing professional inspecting the balcony slab, railing joints, drip edges, and stains on the wall or ceiling below, then sharing a practical plan and estimate. Final waterproofing labour is confirmed after this visit. For booking help, call or WhatsApp Panun Kaergar support from the app or website.",
                'ideal_for' => ['Balcony rain leaks', 'Railing joint seepage', 'Drip-edge failure', 'Ceiling stains below a balcony'],
                'included' => [
                    'On-site inspection of balcony slab, joints, and drip edges',
                    'Practical quote after site review',
                    'Guidance on coating system and drying time',
                    'Clear next-step plan for balcony waterproofing',
                ],
                'excluded' => [
                    'Final waterproofing labour beyond inspection unless agreed on site',
                    'Cost of coatings, membranes, primers, or sealants',
                    'Railing fabrication (book Aluminium & Steel)',
                    'Tile or plaster repair after waterproofing (book Masonry)',
                ],
                'notes' => [
                    'Balcony size, railing joints, and access change the quote.',
                    'Share photos of any damp patch on the wall or room below.',
                    'Inspection fee may be adjusted against the final bill if you proceed through Panun Kaergar.',
                    'Materials are usually extra unless agreed on site.',
                    'For support, use call, WhatsApp, website, or the app profile/contact sections.',
                    'Notify at least 2 hours before the slot for cancellation or rescheduling where possible.',
                ],
                'faqs' => [
                    ["What is covered in {$name}?", 'The booked visit is an on-site inspection and quotation. Final balcony waterproofing labour is confirmed after the survey.'],
                    ['Are materials included?', 'No. Coatings, membranes, and sealants are usually extra unless agreed.'],
                    ['How do I contact Panun Kaergar?', 'Use call, WhatsApp, the website booking form, or the Panun Kaergar app.'],
                    ['Is the inspection fee adjusted later?', 'It may be adjusted against your final waterproofing bill if you proceed through Panun Kaergar.'],
                ],
            ]),
            'bathroom-waterproofing' => self::compose($name, [
                'focus' => 'bathroom floors, wet walls, corners, and leak paths before or after tiling',
                'intro' => "Site-checked {$name} for bathroom wet areas, with a clear quote before work starts.",
                'description' => "{$name} by Panun Kaergar starts with a verified waterproofing professional inspecting the bathroom floor, wet walls, corners, nahani, and leak signs in the room below, then sharing a practical system and estimate. Final waterproofing labour is confirmed after this visit. For booking help, call or WhatsApp Panun Kaergar support from the app or website.",
                'ideal_for' => ['New bathroom before tiling', 'Bathroom leak to the room below', 'Wet-wall seepage', 'Renovation waterproofing'],
                'included' => [
                    'On-site inspection of bathroom floor, walls, corners, and drain',
                    'Practical quote after site review',
                    'Guidance on coating system and cure time before tiling',
                    'Clear next-step plan for bathroom waterproofing',
                ],
                'excluded' => [
                    'Final waterproofing labour beyond inspection unless agreed on site',
                    'Cost of coatings, membranes, primers, or tapes',
                    'Tile removal or retiling (book Masonry)',
                    'Pipe or fixture leak repair (book Plumbing)',
                ],
                'notes' => [
                    'If a pipe is leaking, plumbing repair comes first.',
                    'Tiling should wait until the waterproofing coat has cured.',
                    'Inspection fee may be adjusted against the final bill if you proceed through Panun Kaergar.',
                    'Materials are usually extra unless agreed on site.',
                    'For support, use call, WhatsApp, website, or the app profile/contact sections.',
                    'Notify at least 2 hours before the slot for cancellation or rescheduling where possible.',
                ],
                'faqs' => [
                    ["What is covered in {$name}?", 'The booked visit is an on-site inspection and quotation. Final bathroom waterproofing labour is confirmed after the survey.'],
                    ['Is tiling included?', 'No. Tile removal and retiling are booked under Masonry.'],
                    ['How do I contact Panun Kaergar?', 'Use call, WhatsApp, the website booking form, or the Panun Kaergar app.'],
                    ['Is the inspection fee adjusted later?', 'It may be adjusted against your final waterproofing bill if you proceed through Panun Kaergar.'],
                ],
            ]),
            'water-tank-waterproofing' => self::compose($name, [
                'focus' => 'overhead and underground water tanks, internal coating, cracks, and leak points',
                'intro' => "Site-checked {$name} for home water tanks, with a clear quote before work starts.",
                'description' => "{$name} by Panun Kaergar starts with a verified waterproofing professional inspecting the tank type, access, cracks, joints, and leak signs, then sharing a practical coating plan and estimate. Final waterproofing labour is confirmed after this visit. For booking help, call or WhatsApp Panun Kaergar support from the app or website.",
                'ideal_for' => ['Overhead tank leaks', 'Underground tank seepage', 'Tank crack sealing', 'Internal tank coating'],
                'included' => [
                    'On-site inspection of tank type, access, cracks, and leak points',
                    'Practical quote after site review',
                    'Guidance on cleaning, coating, and refill time',
                    'Clear next-step plan for tank waterproofing',
                ],
                'excluded' => [
                    'Final waterproofing labour beyond inspection unless agreed on site',
                    'Cost of tank coatings, sealants, or cement',
                    'Tank replacement or new tank construction',
                    'Plumbing pipe or motor repair (book Plumbing)',
                ],
                'notes' => [
                    'Overhead and underground tanks are quoted after the inspection.',
                    'The tank usually needs to be emptied and cleaned before coating.',
                    'Inspection fee may be adjusted against the final bill if you proceed through Panun Kaergar.',
                    'Materials are usually extra unless agreed on site.',
                    'For support, use call, WhatsApp, website, or the app profile/contact sections.',
                    'Notify at least 2 hours before the slot for cancellation or rescheduling where possible.',
                ],
                'faqs' => [
                    ["What is covered in {$name}?", 'The booked visit is an on-site inspection and quotation. Final tank waterproofing labour is confirmed after the survey.'],
                    ['Do I need to empty the tank?', 'Usually yes before coating. The professional confirms this on site.'],
                    ['How do I contact Panun Kaergar?', 'Use call, WhatsApp, the website booking form, or the Panun Kaergar app.'],
                    ['Is the inspection fee adjusted later?', 'It may be adjusted against your final waterproofing bill if you proceed through Panun Kaergar.'],
                ],
            ]),
            'waterproofing-inspection' => self::compose($name, [
                'focus' => 'finding whether water is coming from terrace, bathroom, wall, tank, or plumbing',
                'intro' => "On-site {$name} to trace the leak path before any coating or repair work.",
                'description' => "{$name} by Panun Kaergar sends a verified waterproofing professional to inspect damp patches, stains, terrace or bathroom leak points, and tank or wall seepage, then explain the likely cause and next step. Repair or waterproofing work is quoted after this visit. For booking help, call or WhatsApp Panun Kaergar support from the app or website.",
                'ideal_for' => ['Unknown leak source', 'Ceiling stains', 'Seasonal damp', 'Before renovation waterproofing'],
                'included' => [
                    'On-site leak and damp inspection',
                    'Cause note: civil seepage, rain entry, or plumbing leak',
                    'Guidance on the right next service',
                    'Practical quote if waterproofing work is needed',
                ],
                'excluded' => [
                    'Waterproofing labour or materials',
                    'Pipe or fixture leak repair (book Plumbing)',
                    'Tile, plaster, or masonry rebuild (book Masonry)',
                    'Painting after the wall dries (book Painting)',
                ],
                'notes' => [
                    'Share photos of stains and note whether the patch grows after rain or bathroom use.',
                    'If a pipe is actively leaking, plumbing repair may be needed first.',
                    'Inspection fee may be adjusted against the final bill if you proceed through Panun Kaergar.',
                    'Keep the damp area accessible for the visit.',
                    'For support, use call, WhatsApp, website, or the app profile/contact sections.',
                    'Notify at least 2 hours before the slot for cancellation or rescheduling where possible.',
                ],
                'faqs' => [
                    ["What is covered in {$name}?", 'The visit traces the likely water path and advises the next step. Waterproofing labour is quoted separately.'],
                    ['Will you repair the leak in this visit?', 'This booking is for inspection. Repair or coating is confirmed after the cause is clear.'],
                    ['How do I contact Panun Kaergar?', 'Use call, WhatsApp, the website booking form, or the Panun Kaergar app.'],
                    ['Is the inspection fee adjusted later?', 'It may be adjusted against your final waterproofing bill if you proceed through Panun Kaergar.'],
                ],
            ]),
            'wall-seepage-treatment' => self::compose($name, [
                'focus' => 'damp wall patches, salt marks, rising damp, and rain entry on walls',
                'intro' => "Site-checked {$name} for damp and seeping walls, with a clear quote before treatment.",
                'description' => "{$name} by Panun Kaergar starts with a verified waterproofing professional inspecting damp patches, salt marks, plaster damage, and the likely water path, then sharing a practical treatment plan and estimate. Final treatment labour is confirmed after this visit. For booking help, call or WhatsApp Panun Kaergar support from the app or website.",
                'ideal_for' => ['Damp wall patches', 'Salt / efflorescence marks', 'Rising damp', 'Rain seepage on exterior walls'],
                'included' => [
                    'On-site damp and seepage inspection',
                    'Practical treatment quote after diagnosis',
                    'Guidance on drying time and follow-on plaster or paint',
                    'Clear next-step treatment plan',
                ],
                'excluded' => [
                    'Final treatment labour beyond inspection unless agreed on site',
                    'Cost of waterproofing chemicals, coatings, or plaster materials',
                    'Active plumbing leak repair (book Plumbing)',
                    'Painting after damp treatment (book Painting)',
                ],
                'notes' => [
                    'Painting over active damp fails quickly — the water path is treated first.',
                    'Share whether the patch grows after rain or after bathroom use.',
                    'Inspection fee may be adjusted against the final bill if you proceed through Panun Kaergar.',
                    'Materials are usually extra unless agreed on site.',
                    'For support, use call, WhatsApp, website, or the app profile/contact sections.',
                    'Notify at least 2 hours before the slot for cancellation or rescheduling where possible.',
                ],
                'faqs' => [
                    ["What is covered in {$name}?", 'The booked visit is an on-site inspection and quotation. Final wall seepage treatment is confirmed after the survey.'],
                    ['Can I paint after treatment?', 'Paint only after the wall is dry. Painting is booked under Painting.'],
                    ['How do I contact Panun Kaergar?', 'Use call, WhatsApp, the website booking form, or the Panun Kaergar app.'],
                    ['Is the inspection fee adjusted later?', 'It may be adjusted against your final waterproofing bill if you proceed through Panun Kaergar.'],
                ],
            ]),
            'waterproofing-repair' => self::compose($name, [
                'focus' => 'failed old coating, cracks, ponding water, and repeat leaks',
                'intro' => "Site-checked {$name} for failed waterproofing, with a clear quote before repair.",
                'description' => "{$name} by Panun Kaergar starts with a verified waterproofing professional inspecting failed coating, cracks, ponding, and repeat leak points, then sharing a practical repair plan and estimate. Final repair labour is confirmed after this visit. For booking help, call or WhatsApp Panun Kaergar support from the app or website.",
                'ideal_for' => ['Repeat terrace leaks', 'Failed old coating', 'Cracked waterproof layer', 'Ponding water on slabs'],
                'included' => [
                    'On-site inspection of failed waterproofing and leak points',
                    'Practical repair quote after diagnosis',
                    'Guidance on patch repair vs full redo',
                    'Clear next-step repair plan',
                ],
                'excluded' => [
                    'Final repair labour beyond inspection unless agreed on site',
                    'Cost of coatings, membranes, primers, or cement',
                    'Full slab rebuild or tiling (book Masonry)',
                    'Plumbing leak repair (book Plumbing)',
                ],
                'notes' => [
                    'Some failed systems need a full redo rather than a patch — this is confirmed on site.',
                    'Share photos of the leak and any previous waterproofing work.',
                    'Inspection fee may be adjusted against the final bill if you proceed through Panun Kaergar.',
                    'Materials are usually extra unless agreed on site.',
                    'For support, use call, WhatsApp, website, or the app profile/contact sections.',
                    'Notify at least 2 hours before the slot for cancellation or rescheduling where possible.',
                ],
                'faqs' => [
                    ["What is covered in {$name}?", 'The booked visit is an on-site inspection and quotation. Final waterproofing repair labour is confirmed after the survey.'],
                    ['Can old coating always be patched?', 'Not always. If the old layer has failed widely, a redo may be advised on site.'],
                    ['How do I contact Panun Kaergar?', 'Use call, WhatsApp, the website booking form, or the Panun Kaergar app.'],
                    ['Is the inspection fee adjusted later?', 'It may be adjusted against your final waterproofing bill if you proceed through Panun Kaergar.'],
                ],
            ]),
            default => throw new RuntimeException("Unknown waterproofing content profile for service: {$name}"),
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
        foreach (['Expert Waterproofing', 'Site Inspection First', 'Verified Professionals'] as $i => $text) {
            $highlights[] = ['icon' => $icons[$i], 'text' => $text, 'color' => $colors[$i], 'sort_order' => $i];
        }

        $steps = [
            ['icon' => 'calendar', 'title' => 'Book inspection', 'description' => "Share photos and leak details for {$name}."],
            ['icon' => 'verified', 'title' => 'Professional assigned', 'description' => 'A verified Panun Kaergar waterproofing professional confirms the visit.'],
            ['icon' => 'location', 'title' => 'On-site check', 'description' => 'Leak path, surface condition, and access are reviewed.', 'image' => 'thumb'],
            ['icon' => 'tools', 'title' => 'Quote & plan', 'description' => 'System, drying time, and estimate are explained clearly.', 'image' => 'cover'],
            ['icon' => 'quality', 'title' => 'Next steps', 'description' => 'Work proceeds when scope and materials are agreed.'],
        ];

        return [
            'short_description' => "Expert {$name} by verified Panun Kaergar waterproofing professionals — book inspection first.",
            'intro' => $p['intro'],
            'description' => $p['description'],
            'card_highlights' => $highlights,
            'process_steps' => $steps,
            'perfect_for' => self::items($p['ideal_for'], ['home', 'building', 'sparkle', 'tools'], 'text'),
            'whats_included' => self::items($p['included'], ['tools', 'check', 'quality', 'sparkle'], 'title'),
            'good_to_know' => self::items($p['notes'], ['check', 'home', 'tools', 'quality', 'calendar', 'sparkle'], 'title'),
            'whats_not_included' => self::items($p['excluded'], ['tools', 'check', 'quality', 'sparkle'], 'title'),
            'faqs' => $p['faqs'],
            'variant_desc' => "Verified Panun Kaergar waterproofing professional inspects the site for {$name}, confirms practical scope, and advises the right plan and estimate.",
            'variant_note' => 'Inspection fee may be adjusted against your final waterproofing bill if you proceed with the full service through Panun Kaergar.',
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
