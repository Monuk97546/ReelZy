<?php

declare(strict_types=1);

namespace ReelZy\Services\Providers;

use ReelZy\Helpers\Crypto;
use ReelZy\Models\Setting;
use ReelZy\Services\Contracts\DownloaderProviderInterface;

final class ProviderFactory
{
    public static function createFromSettings(): ?DownloaderProviderInterface
    {
        $providerKey = strtolower(trim(Setting::getSafe('api_provider', 'ytdlp')));
        if ($providerKey === 'ytdlp') {
            return new YtDlpProvider(
                Setting::getSafe('ytdlp_path', ''),
                Setting::getSafe('ffmpeg_path', '')
            );
        }

        $config = [
            'endpoint'      => Setting::getSafe('api_endpoint', ''),
            'host'          => Setting::getSafe('api_host', ''),
            'api_key'       => Crypto::decrypt(Setting::getSafe('api_key', '')),
            'method'        => Setting::getSafe('api_method', 'GET'),
            'url_param'     => Setting::getSafe('api_url_param', 'url'),
            'auth_header'   => Setting::getSafe('api_auth_header', 'Authorization'),
            'auth_prefix'   => Setting::getSafe('api_auth_prefix', 'Bearer'),
            'extra_headers' => Setting::getSafe('api_extra_headers', ''),
            'paths'         => [
                'video'     => Setting::getSafe('api_path_video', ''),
                'thumbnail' => Setting::getSafe('api_path_thumbnail', ''),
                'title'     => Setting::getSafe('api_path_title', ''),
                'author'    => Setting::getSafe('api_path_author', ''),
                'duration'  => Setting::getSafe('api_path_duration', ''),
            ],
        ];

        return match ($providerKey) {
            'rapidapi'     => new RapidApiProvider($config),
            'meta_graph'   => new MetaGraphProvider($config),
            'generic_json' => new GenericJsonApiProvider($config, 'Custom Authorized JSON API'),
            default        => null,
        };
    }
}
