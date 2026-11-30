<?php

return [

    'default_model' => [
        'input_per_1m' => 0.15,
        'output_per_1m' => 0.60,
        'cached_input_per_1m' => 0.075,
        'image_per_unit' => 0.04,
        'embedding_per_1m' => 0.02,
    ],

    'models' => [
        'gpt-4o-mini' => [
            'input_per_1m' => 0.15,
            'output_per_1m' => 0.60,
            'cached_input_per_1m' => 0.075,
        ],
        'gpt-4o' => [
            'input_per_1m' => 2.50,
            'output_per_1m' => 10.00,
            'cached_input_per_1m' => 1.25,
        ],
        'claude-3-5-haiku-latest' => [
            'input_per_1m' => 0.80,
            'output_per_1m' => 4.00,
            'cached_input_per_1m' => 0.08,
        ],
        'claude-sonnet-4-20250514' => [
            'input_per_1m' => 3.00,
            'output_per_1m' => 15.00,
            'cached_input_per_1m' => 0.30,
        ],
        'gemini-2.5-flash' => [
            'input_per_1m' => 0.15,
            'output_per_1m' => 0.60,
            'cached_input_per_1m' => 0.0375,
        ],
        'text-embedding-3-small' => [
            'embedding_per_1m' => 0.02,
        ],
    ],

];
