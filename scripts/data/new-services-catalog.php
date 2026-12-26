<?php

/**
 * New services catalog (add-only):
 *   - Slab Cutting          -> Masonry Services > Masonry Repair       (existing parents)
 *   - Hamam Cleaning        -> Cleaning Services > Home & Commercial Cleaning (existing parents)
 *   - Electric Hamam        -> NEW category with Install + Repair sub-categories
 *
 * "Hamam" = traditional Kashmiri heated-floor bathing room.
 * Every service is inspection-first with a single "Book Inspection" variant.
 *
 * Parents marked `existing` are looked up by slug and never modified.
 */

if (! function_exists('new_svc_variant')) {
    function new_svc_variant(string $key, string $title, float $price): array
    {
        return [
            'variant_key' => $key,
            'title' => $title,
            'variation_label' => $title,
            'price' => $price,
        ];
    }
}

return [
    // Existing parents (lookup only)
    'existing_categories' => [
        'masonry' => 'masonry',
        'masonry-repair' => 'masonry-repair',
        'cleaning' => 'cleaning',
        'home-commercial-cleaning' => 'home-commercial-cleaning',
    ],

    // New category tree (created / refreshed)
    'new_category' => [
        'name' => 'Electric Hamam',
        'slug' => 'electric-hamam',
        'description' => 'Electric hamam (heated floor bathing room) installation and repair across Kashmir by verified Panun Kaergar professionals.',
        'sort_order' => 1,
        'is_featured' => 0,
    ],
    'new_sub_categories' => [
        [
            'name' => 'Electric Hamam Install',
            'slug' => 'electric-hamam-install',
            'description' => 'Electric hamam heating installation — inspection first, then a clear quote.',
            'sort_order' => 1,
        ],
        [
            'name' => 'Electric Hamam Repair',
            'slug' => 'electric-hamam-repair',
            'description' => 'Electric hamam fault finding and repair — inspection first, then a clear quote.',
            'sort_order' => 2,
        ],
    ],

    'services' => [
        [
            'name' => 'Slab Cutting',
            'slug' => 'slab-cutting',
            'profile' => 'slab-cutting',
            'parent_category_slug' => 'masonry',
            'sub_category_slug' => 'masonry-repair',
            'base_price' => 299.0,
            'variants' => [
                new_svc_variant('book-inspection', 'Book Inspection', 299.0),
            ],
        ],
        [
            'name' => 'Hamam Cleaning',
            'slug' => 'hamam-cleaning',
            'profile' => 'hamam-cleaning',
            'parent_category_slug' => 'cleaning',
            'sub_category_slug' => 'home-commercial-cleaning',
            'base_price' => 50.0,
            'variants' => [
                new_svc_variant('book-inspection', 'Book Inspection', 50.0),
            ],
        ],
        [
            'name' => 'Electric Hamam Install',
            'slug' => 'electric-hamam-install-service',
            'profile' => 'electric-hamam-install',
            'parent_category_slug' => 'electric-hamam',
            'sub_category_slug' => 'electric-hamam-install',
            'base_price' => 50.0,
            'variants' => [
                new_svc_variant('book-inspection', 'Book Inspection', 50.0),
            ],
        ],
        [
            'name' => 'Electric Hamam Repair',
            'slug' => 'electric-hamam-repair-service',
            'profile' => 'electric-hamam-repair',
            'parent_category_slug' => 'electric-hamam',
            'sub_category_slug' => 'electric-hamam-repair',
            'base_price' => 50.0,
            'variants' => [
                new_svc_variant('book-inspection', 'Book Inspection', 50.0),
            ],
        ],
    ],
];
