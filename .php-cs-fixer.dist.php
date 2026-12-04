<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;
use PhpCsFixer\Runner\Parallel\ParallelConfigFactory;

$finder = (new Finder())
    ->in([
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])
    ->exclude([
        'var',
        'vendor',
    ]);

return (new Config())
    ->setUnsupportedPhpVersionAllowed(PHP_VERSION_ID >= 80600 && PHP_VERSION_ID < 80700)
    ->setParallelConfig(ParallelConfigFactory::detect())
    ->setRiskyAllowed(true)
    ->setRules([
        // Najnowszy standard PER-CS (3.x) oraz migracja pod PHP 8.3+
        '@PER-CS' => true,
        '@PER-CS:risky' => true,
        '@PHP8x3Migration' => true,
        '@PHP8x2Migration:risky' => true,

        // Maksymalny rygor i wydajność (risky)
        'declare_strict_types' => true,
        'strict_param' => true,
        'strict_comparison' => true,
        'native_function_invocation' => [
            'include' => ['@compiler_optimized'],
            'scope' => 'namespaced',
            'strict' => true,
        ],
        'native_constant_invocation' => [
            'fix_built_in' => true,
            'scope' => 'namespaced',
            'strict' => true,
        ],

        // Eliminacja przestarzałych zapisów (PER-CS 3.1)
        'modernize_types_casting' => true,
        'no_alias_language_construct_call' => true,
        'switch_case_semicolon_to_colon' => true,
        'no_alternative_syntax' => true,
        'use_arrow_functions' => true,
        'single_line_empty_body' => true,
        'void_return' => true,
        'nullable_type_declaration_for_default_null_value' => true,

        // Czystość importów i struktury klas
        'no_unused_imports' => true,
        'global_namespace_import' => [
            'import_classes' => true,
            'import_constants' => false,
            'import_functions' => false,
        ],
        'ordered_imports' => [
            'sort_algorithm' => 'alpha',
            'imports_order' => ['class', 'function', 'const'],
        ],
        'ordered_class_elements' => [
            'order' => [
                'use_trait',
                'case',
                'constant_public',
                'constant_protected',
                'constant_private',
                'property_public',
                'property_protected',
                'property_private',
                'construct',
                'destruct',
                'magic',
                'phpunit',
                'method_public',
                'method_protected',
                'method_private',
            ],
        ],
    ])
    ->setFinder($finder);
