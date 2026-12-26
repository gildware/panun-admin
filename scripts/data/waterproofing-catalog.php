<?php

/**
 * Waterproofing Services catalog — new main category, inspection-first.
 *
 * Add-only. Does not subscribe providers.
 */

if (! function_exists('waterproofing_variant')) {
    function waterproofing_variant(string $key, string $title, float $price): array
    {
        return [
            'variant_key' => $key,
            'title' => $title,
            'variation_label' => $title,
            'price' => $price,
        ];
    }
}

$inspection = static fn (float $price): array => [
    waterproofing_variant('book-inspection', 'Book Inspection', $price),
];

return [
    'category' => [
        'name' => 'Waterproofing Services',
        'slug' => 'waterproofing',
        'description' => 'Terrace, balcony, bathroom, water tank, damp wall, and waterproofing repair across Kashmir by verified Panun Kaergar professionals.',
        'sort_order' => 15,
        'is_featured' => 0,
    ],
    'sub_categories' => [
        [
            'name' => 'Terrace & Exterior',
            'slug' => 'terrace-exterior-waterproofing',
            'description' => 'Terrace and balcony waterproofing — inspection first, then a clear quote.',
            'sort_order' => 1,
        ],
        [
            'name' => 'Bathroom & Wet Areas',
            'slug' => 'bathroom-wet-area-waterproofing',
            'description' => 'Bathroom and wet-area waterproofing — inspection first, then a clear quote.',
            'sort_order' => 2,
        ],
        [
            'name' => 'Water Tanks',
            'slug' => 'water-tank-waterproofing',
            'description' => 'Overhead and underground water tank waterproofing — inspection first.',
            'sort_order' => 3,
        ],
        [
            'name' => 'Damp & Seepage',
            'slug' => 'damp-seepage-treatment',
            'description' => 'Leak inspection, wall seepage treatment, and waterproofing repair.',
            'sort_order' => 4,
        ],
    ],
    'services' => [
        [
            'name' => 'Terrace Waterproofing',
            'slug' => 'terrace-waterproofing',
            'profile' => 'terrace-waterproofing',
            'sub_category_slug' => 'terrace-exterior-waterproofing',
            'base_price' => 299.0,
            'variants' => $inspection(299.0),
        ],
        [
            'name' => 'Balcony Waterproofing',
            'slug' => 'balcony-waterproofing',
            'profile' => 'balcony-waterproofing',
            'sub_category_slug' => 'terrace-exterior-waterproofing',
            'base_price' => 299.0,
            'variants' => $inspection(299.0),
        ],
        [
            'name' => 'Bathroom Waterproofing',
            'slug' => 'bathroom-waterproofing',
            'profile' => 'bathroom-waterproofing',
            'sub_category_slug' => 'bathroom-wet-area-waterproofing',
            'base_price' => 299.0,
            'variants' => $inspection(299.0),
        ],
        [
            'name' => 'Water Tank Waterproofing',
            'slug' => 'water-tank-waterproofing-service',
            'profile' => 'water-tank-waterproofing',
            'sub_category_slug' => 'water-tank-waterproofing',
            'base_price' => 299.0,
            'variants' => $inspection(299.0),
        ],
        [
            'name' => 'Waterproofing Inspection',
            'slug' => 'waterproofing-inspection',
            'profile' => 'waterproofing-inspection',
            'sub_category_slug' => 'damp-seepage-treatment',
            'base_price' => 199.0,
            'variants' => $inspection(199.0),
        ],
        [
            'name' => 'Wall Seepage Treatment',
            'slug' => 'wall-seepage-treatment',
            'profile' => 'wall-seepage-treatment',
            'sub_category_slug' => 'damp-seepage-treatment',
            'base_price' => 199.0,
            'variants' => $inspection(199.0),
        ],
        [
            'name' => 'Waterproofing Repair',
            'slug' => 'waterproofing-repair',
            'profile' => 'waterproofing-repair',
            'sub_category_slug' => 'damp-seepage-treatment',
            'base_price' => 199.0,
            'variants' => $inspection(199.0),
        ],
    ],
];
