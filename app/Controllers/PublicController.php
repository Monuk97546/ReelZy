<?php

declare(strict_types=1);

namespace ReelZy\Controllers;

use ReelZy\Helpers\Security;
use ReelZy\Helpers\View;
use ReelZy\Middleware\MaintenanceMiddleware;
use ReelZy\Models\Setting;
use ReelZy\Services\AnalyticsService;
use ReelZy\Services\AudioExtractor;
use ReelZy\Services\InstagramDownloader;

final class PublicController
{
    public function home(): void
    {
        Security::sendSecurityHeaders(false);
        Security::startSession(false);
        MaintenanceMiddleware::handle(false);

        $settings = Setting::allSafe();
        AnalyticsService::track('home');

        $baseUrl = Security::baseUrl();
        $siteName = $settings['site_name'] ?? 'ReelZy';
        $seoTitle = $settings['seo_title'] ?: "Instagram Reels Downloader – {$siteName}";
        $seoDesc = $settings['seo_description'] ?: 'Download public Instagram Reels in original MP4 quality with ReelZy.';
        $seoKeywords = $settings['seo_keywords'] ?: 'Instagram Reels Downloader, download Instagram Reels, ReelZy';

        $prefillUrl = isset($_GET['url']) && is_string($_GET['url']) ? trim(substr($_GET['url'], 0, 2048)) : '';
        $downloader = new InstagramDownloader();

        $schemaFlags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
        $schema = [
            '@context' => 'https://schema.org',
            '@graph'   => [
                [
                    '@type' => 'WebSite',
                    '@id'   => $baseUrl . '/#website',
                    'name'  => $siteName,
                    'url'   => $baseUrl . '/',
                ],
                [
                    '@type' => 'Organization',
                    '@id'   => $baseUrl . '/#organization',
                    'name'  => $siteName,
                    'url'   => $baseUrl . '/',
                    'logo'  => $baseUrl . '/assets/images/og-cover.jpg',
                ],
                [
                    '@type'               => 'WebApplication',
                    'name'                => $seoTitle,
                    'url'                 => $baseUrl . '/',
                    'applicationCategory' => 'MultimediaApplication',
                    'operatingSystem'     => 'Any',
                    'description'         => $seoDesc,
                    'offers'              => [
                        '@type'         => 'Offer',
                        'price'         => '0',
                        'priceCurrency' => 'USD',
                    ],
                ],
                [
                    '@type'      => 'FAQPage',
                    'mainEntity' => $this->homeFaqSchema(),
                ],
            ],
        ];

        View::render('public/home', [
            'settings'      => $settings,
            'activeNav'     => 'home',
            'pageTitle'     => $seoTitle,
            'metaDesc'      => $seoDesc,
            'metaKeywords'  => $seoKeywords,
            'canonicalUrl'  => $baseUrl . '/',
            'baseUrl'       => $baseUrl,
            'csrfToken'     => Security::csrfToken('public_api'),
            'prefillUrl'    => $prefillUrl,
            'apiConfigured' => $downloader->isConfigured(),
            'schemaJson'    => json_encode($schema, $schemaFlags),
            'faqs'          => $this->homeFaqs(),
        ], 'public');
    }

    public function audio(): void
    {
        Security::sendSecurityHeaders(false);
        Security::startSession(false);
        MaintenanceMiddleware::handle(false);

        $settings = Setting::allSafe();
        AnalyticsService::track('audio');

        $baseUrl = Security::baseUrl();
        $siteName = $settings['site_name'] ?? 'ReelZy';
        $seoTitle = $settings['seo_audio_title'] ?: "Instagram Reel Audio Downloader – {$siteName}";
        $seoDesc = $settings['seo_audio_description'] ?: 'Extract clean MP3 audio from supported public Instagram Reels using ReelZy.';
        $seoKeywords = $settings['seo_audio_keywords'] ?: 'Instagram Reel Audio Downloader, Reel to MP3, ReelZy';

        $prefillUrl = isset($_GET['url']) && is_string($_GET['url']) ? trim(substr($_GET['url'], 0, 2048)) : '';
        $downloader = new InstagramDownloader();
        $ffmpegStatus = AudioExtractor::status();

        $schemaFlags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
        $schema = [
            '@context' => 'https://schema.org',
            '@graph'   => [
                [
                    '@type'               => 'WebApplication',
                    'name'                => $seoTitle,
                    'url'                 => $baseUrl . '/reel-audio',
                    'applicationCategory' => 'MultimediaApplication',
                    'operatingSystem'     => 'Any',
                    'description'         => $seoDesc,
                    'offers'              => [
                        '@type'         => 'Offer',
                        'price'         => '0',
                        'priceCurrency' => 'USD',
                    ],
                ],
                [
                    '@type'           => 'BreadcrumbList',
                    'itemListElement' => [
                        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $baseUrl . '/'],
                        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Reel Audio Downloader', 'item' => $baseUrl . '/reel-audio'],
                    ],
                ],
                [
                    '@type'      => 'FAQPage',
                    'mainEntity' => $this->audioFaqSchema(),
                ],
            ],
        ];

        View::render('public/audio', [
            'settings'       => $settings,
            'activeNav'      => 'audio',
            'pageTitle'      => $seoTitle,
            'metaDesc'       => $seoDesc,
            'metaKeywords'   => $seoKeywords,
            'canonicalUrl'   => $baseUrl . '/reel-audio',
            'baseUrl'        => $baseUrl,
            'csrfToken'      => Security::csrfToken('public_api'),
            'prefillUrl'     => $prefillUrl,
            'apiConfigured'  => $downloader->isConfigured(),
            'ffmpegStatus'   => $ffmpegStatus,
            'defaultBitrate' => Setting::intSafe('default_audio_bitrate', 192),
            'schemaJson'     => json_encode($schema, $schemaFlags),
            'faqs'           => $this->audioFaqs(),
        ], 'public');
    }

    public function legal(string $slug): void
    {
        Security::sendSecurityHeaders(false);
        Security::startSession(false);
        MaintenanceMiddleware::handle(false);

        $allowed = ['about', 'privacy-policy', 'terms-of-service', 'disclaimer', 'contact'];
        $isNotFound = !in_array($slug, $allowed, true);
        if ($isNotFound) {
            http_response_code(404);
            $slug = 'about';
        }

        $settings = Setting::allSafe();
        $siteName = $settings['site_name'] ?? 'ReelZy';
        if (!$isNotFound) {
            AnalyticsService::track('legal:' . $slug);
        }

        $metaMap = [
            'about' => [
                'title' => 'About',
                'desc'  => "Learn about {$siteName}, a fast, privacy-focused tool for saving public Instagram Reels (MP4) and extracting MP3 audio you own or have permission to download.",
                'kw'    => "about {$siteName}, Instagram Reels downloader, Reel audio MP3 tool",
                'type'  => 'AboutPage',
            ],
            'privacy-policy' => [
                'title' => 'Privacy Policy',
                'desc'  => "Read the {$siteName} Privacy Policy. Learn how we handle privacy-preserving analytics, session-bound temporary media files, and theme preferences.",
                'kw'    => "{$siteName} privacy policy, data protection, temporary files",
                'type'  => 'WebPage',
            ],
            'terms-of-service' => [
                'title' => 'Terms of Service',
                'desc'  => "Review the {$siteName} Terms of Service, permitted use guidelines, copyright rules, and responsibilities when saving public Instagram Reels or audio.",
                'kw'    => "{$siteName} terms of service, permitted use, copyright policy",
                'type'  => 'WebPage',
            ],
            'disclaimer' => [
                'title' => 'Disclaimer',
                'desc'  => "Legal disclaimer for {$siteName}. {$siteName} is an independent utility not affiliated with, endorsed by, or sponsored by Instagram or Meta Platforms.",
                'kw'    => "{$siteName} disclaimer, Instagram copyright notice",
                'type'  => 'WebPage',
            ],
            'contact' => [
                'title' => 'Contact',
                'desc'  => "Contact the {$siteName} team for support, feedback, or copyright and takedown inquiries regarding our Instagram Reels and audio downloader.",
                'kw'    => "contact {$siteName}, support, copyright takedown",
                'type'  => 'ContactPage',
            ],
        ];
        $meta = $metaMap[$slug];
        $title = $meta['title'];
        $baseUrl = Security::baseUrl();
        $canonical = $baseUrl . '/' . $slug;
        $schemaFlags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
        $schema = [
            '@context' => 'https://schema.org',
            '@graph'   => [
                [
                    '@type'       => $meta['type'],
                    'name'        => "{$title} – {$siteName}",
                    'url'         => $canonical,
                    'description' => $meta['desc'],
                    'isPartOf'    => ['@id' => $baseUrl . '/#website'],
                ],
                [
                    '@type'           => 'BreadcrumbList',
                    'itemListElement' => [
                        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $baseUrl . '/'],
                        ['@type' => 'ListItem', 'position' => 2, 'name' => $title, 'item' => $canonical],
                    ],
                ],
            ],
        ];

        View::render('public/legal', [
            'settings'     => $settings,
            'activeNav'    => '',
            'slug'         => $slug,
            'sectionTitle' => $title,
            'pageTitle'    => "{$title} – {$siteName}",
            'metaDesc'     => $meta['desc'],
            'metaKeywords' => $meta['kw'],
            'metaRobots'   => $isNotFound ? 'noindex, nofollow' : 'index, follow',
            'canonicalUrl' => $canonical,
            'baseUrl'      => $baseUrl,
            'csrfToken'    => Security::csrfToken('public_api'),
            'schemaJson'   => $isNotFound ? '' : json_encode($schema, $schemaFlags),
        ], 'public');
    }

    public function notFound(): void
    {
        Security::sendSecurityHeaders(false);
        if (!headers_sent()) {
            http_response_code(404);
            header('X-Robots-Tag: noindex, nofollow');
        }

        View::render('public/not_found', [
            'settings' => Setting::allSafe(),
        ]);
    }

    /**
     * @return array<int, array{q: string, a: string}>
     */
    private function homeFaqs(): array
    {
        return [
            [
                'q' => 'How do I use the Instagram Reels Downloader?',
                'a' => 'Open the public Instagram Reel you want to save, copy its URL from the share menu or browser address bar, paste it into the input box above, and click Download Reel. Once loaded, preview the video and click Download MP4.',
            ],
            [
                'q' => 'Can I download any Instagram Reel?',
                'a' => 'ReelZy only supports public Instagram Reels that you own or have explicit permission from the copyright holder to download. Private, restricted, deleted, or login-gated content is not supported.',
            ],
            [
                'q' => 'Why does a private Instagram Reel fail to download?',
                'a' => 'ReelZy respects Instagram privacy settings, copyright laws, and technical access controls. We never bypass private account permissions, authentication barriers, or ask for your Instagram password.',
            ],
            [
                'q' => 'What video quality and format are supported?',
                'a' => 'Reels are saved in standard MP4 format at the highest available original resolution, preserving smooth playback across iOS, Android, macOS, and Windows.',
            ],
            [
                'q' => 'Can I extract only the MP3 audio from a Reel?',
                'a' => 'Yes. Visit our dedicated Reel Audio Downloader page or click "Extract Audio (MP3)" right below any loaded video preview to convert supported Reels into downloadable MP3 files.',
            ],
            [
                'q' => 'Do you keep copies of downloaded Reels or require an account?',
                'a' => 'No account or registration is required. Downloaded media is stored only in temporary, session-restricted storage so you can preview and save it, and is deleted automatically shortly afterward.',
            ],
        ];
    }

    /**
     * @return array<int, array{q: string, a: string}>
     */
    private function audioFaqs(): array
    {
        return [
            [
                'q' => 'How does the Instagram Reel Audio Downloader work?',
                'a' => 'Paste a valid public Instagram Reel link, choose your preferred MP3 quality (128 to 320 kbps), and click Fetch Audio. ReelZy prepares the audio track cleanly and lets you preview and download the MP3.',
            ],
            [
                'q' => 'Can I listen to the audio before downloading it?',
                'a' => 'Yes. Once extraction completes, a built-in audio player displays the track details with Play/Pause controls, a progress scrubber, duration, and mute toggle so you can verify the MP3 before saving it.',
            ],
            [
                'q' => 'Which MP3 bitrate should I select?',
                'a' => '192 kbps is an ideal default offering crisp audio quality with compact file sizes. Choose 128 kbps for smaller voice/podcast clips, or 320 kbps when preserving maximum fidelity from music-heavy Reels.',
            ],
            [
                'q' => 'Why might audio extraction fail for a specific Reel?',
                'a' => 'Extraction requires a public Reel containing an audio track. Silent or muted Reels, private or deleted Reels, and restricted media cannot be converted to MP3.',
            ],
            [
                'q' => 'Are downloaded audio files copyright-free?',
                'a' => 'No. Always verify licensing and ownership before reusing extracted audio. Only download audio from Reels that you created or have explicit permission to save.',
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function homeFaqSchema(): array
    {
        return array_map(static fn(array $item): array => [
            '@type'          => 'Question',
            'name'           => $item['q'],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['a']],
        ], $this->homeFaqs());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function audioFaqSchema(): array
    {
        return array_map(static fn(array $item): array => [
            '@type'          => 'Question',
            'name'           => $item['q'],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['a']],
        ], $this->audioFaqs());
    }
}
