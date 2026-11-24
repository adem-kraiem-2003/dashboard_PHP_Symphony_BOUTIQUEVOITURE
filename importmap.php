<?php

/**
 * Returns the importmap for this application.
 *
 * - "path" is a path inside the asset mapper system. Use the
 *     "debug:asset-map" command to see the full list of paths.
 *
 * - "entrypoint" (JavaScript only) set to true for any module that will
 *     be used as an "entrypoint" (and passed to the importmap() Twig function).
 *
 * The "importmap:require" command can be used to add new entries to this file.
 */
return [
    'app' => [
        'path' => './assets/app.js',
        'entrypoint' => true,
    ],
    // Homepage only: video hero (GSAP), scroll reveals (ScrollTrigger), optional Three.js layer.
    'home' => [
        'path' => './assets/home.js',
        'entrypoint' => true,
    ],
    // Catalogue and listing pages: filters, gallery.
    'catalogue' => [
        'path' => './assets/catalogue.js',
        'entrypoint' => true,
    ],
    // Member space and back office; inbox, comparison, dealers, help centre and publish form add to it.
    'space' => [
        'path' => './assets/space.js',
        'entrypoint' => true,
    ],
    'messages' => [
        'path' => './assets/messages.js',
        'entrypoint' => true,
    ],
    'compare' => [
        'path' => './assets/compare.js',
        'entrypoint' => true,
    ],
    'dealers' => [
        'path' => './assets/dealers.js',
        'entrypoint' => true,
    ],
    'help' => [
        'path' => './assets/help.js',
        'entrypoint' => true,
    ],
    'publish' => [
        'path' => './assets/publish.js',
        'entrypoint' => true,
    ],
    'gsap' => [
        'version' => '3.15.1',
    ],
    'gsap/ScrollTrigger' => [
        'version' => '3.15.1',
    ],
    'three' => [
        'version' => '0.187.0',
    ],
];
