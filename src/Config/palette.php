<?php

declare(strict_types=1);

/**
 * Obsidian Bordeaux WCAG 2.2 AA (>= 4.5:1 on OLED dark surfaces) username color allowlist.
 * Minimum contrast ratios below are verified against #1C1317 (highest elevated dark card surface)
 * and exceed 4.5:1 across #000000, #0B0709, #140E11, and #1C1317.
 */
return [
    'default' => '#F3ECEE',
    'surfaces' => [
        'oled' => '#000000',
        'obsidian' => '#0B0709',
        'card' => '#140E11',
        'elevated' => '#1C1317',
    ],
    'username_colors' => [
        '#F3ECEE' => ['hex' => '#F3ECEE', 'label' => 'Alabaster Pearl', 'min_contrast' => 15.62],
        '#D88C9A' => ['hex' => '#D88C9A', 'label' => 'Rose Bordeaux', 'min_contrast' => 7.05],
        '#EAE2E5' => ['hex' => '#EAE2E5', 'label' => 'Bone Silk', 'min_contrast' => 14.29],
        '#EE7D95' => ['hex' => '#EE7D95', 'label' => 'Crimson Rose', 'min_contrast' => 6.93],
        '#F48A8E' => ['hex' => '#F48A8E', 'label' => 'Coral Garnet', 'min_contrast' => 7.68],
        '#E6C692' => ['hex' => '#E6C692', 'label' => 'Vintage Gold', 'min_contrast' => 11.13],
        '#90D4B0' => ['hex' => '#90D4B0', 'label' => 'Emerald Mint', 'min_contrast' => 10.59],
        '#93C6F6' => ['hex' => '#93C6F6', 'label' => 'Ice Cerulean', 'min_contrast' => 10.09],
        '#C6A8F4' => ['hex' => '#C6A8F4', 'label' => 'Amethyst Mist', 'min_contrast' => 8.93],
        '#ECA87C' => ['hex' => '#ECA87C', 'label' => 'Amber Peach', 'min_contrast' => 9.06],
        '#E6B8C2' => ['hex' => '#E6B8C2', 'label' => 'Blush Silk', 'min_contrast' => 10.39],
        '#F0A3B0' => ['hex' => '#F0A3B0', 'label' => 'Velvet Rose', 'min_contrast' => 9.15],
        '#E8C5A0' => ['hex' => '#E8C5A0', 'label' => 'Champagne Gold', 'min_contrast' => 11.19],
        '#F2B880' => ['hex' => '#F2B880', 'label' => 'Warm Amber', 'min_contrast' => 10.34],
        '#E5989B' => ['hex' => '#E5989B', 'label' => 'Dusty Coral', 'min_contrast' => 8.05],
        '#9CD3B0' => ['hex' => '#9CD3B0', 'label' => 'Sage Mint', 'min_contrast' => 10.70],
        '#8ECAE6' => ['hex' => '#8ECAE6', 'label' => 'Frost Mist', 'min_contrast' => 10.17],
        '#C8B6FF' => ['hex' => '#C8B6FF', 'label' => 'Iris Quartz', 'min_contrast' => 10.04],
        '#D6CFCB' => ['hex' => '#D6CFCB', 'label' => 'Ash Silver', 'min_contrast' => 11.82],
        '#FFB4A2' => ['hex' => '#FFB4A2', 'label' => 'Apricot Bloom', 'min_contrast' => 10.65],
    ],
];
