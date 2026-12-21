<?php

declare(strict_types=1);

return [
    'name'    => 'ReelZy',
    'version' => '1.0.0',
    'ad_placements' => [
        'homepage_top'     => 'Homepage Top',
        'homepage_between' => 'Homepage Between Sections',
        'homepage_bottom'  => 'Homepage Bottom',
        'audio_top'        => 'Audio Page Top',
        'audio_between'    => 'Audio Page Between Sections',
        'audio_bottom'     => 'Audio Page Bottom',
        'footer'           => 'Footer Advertisement',
    ],
    'api_providers' => [
        'ytdlp'        => 'yt-dlp (Direct Local CLI – No API Key)',
        'rapidapi'     => 'RapidAPI – Instagram Downloader API',
        'meta_graph'   => 'Meta / Instagram Graph API (Own Reels)',
        'generic_json' => 'Custom Authorized JSON API',
        'none'         => 'Disabled (Turn Off Downloads)',
    ],
    'allowed_bitrates' => [128, 192, 256, 320],
];
