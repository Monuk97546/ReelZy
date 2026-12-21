<?php

declare(strict_types=1);

namespace ReelZy\Controllers;

use ReelZy\Helpers\Env;
use ReelZy\Helpers\Logger;
use ReelZy\Helpers\Response;
use ReelZy\Helpers\Security;
use ReelZy\Helpers\UrlValidator;
use ReelZy\Middleware\CsrfMiddleware;
use ReelZy\Middleware\MaintenanceMiddleware;
use ReelZy\Models\DownloadLog;
use ReelZy\Services\AudioExtractor;
use ReelZy\Services\DownloadException;
use ReelZy\Services\RateLimiter;
use ReelZy\Services\TempFileManager;
use ReelZy\Services\VideoDownloader;

final class DownloadApiController
{
    public function fetchVideo(): void
    {
        $this->prepareApi();
        $payload = $this->readJsonBody();
        $rawUrl = is_string($payload['url'] ?? null) ? trim($payload['url']) : '';
        $domain = UrlValidator::extractDomain($rawUrl);

        try {
            $service = new VideoDownloader();
            $result = $service->fetchVideo($rawUrl, true);

            DownloadLog::record('video', 'instagram.com', 'success');

            Response::json([
                'ok'   => true,
                'data' => [
                    'type'               => 'video',
                    'shortcode'          => $result['shortcode'],
                    'canonical_url'      => $result['canonical_url'],
                    'title'              => $result['title'],
                    'author'             => $result['author'],
                    'duration'           => $result['duration'],
                    'duration_formatted' => $result['duration_formatted'],
                    'width'              => $result['width'],
                    'height'             => $result['height'],
                    'resolution'         => $result['resolution'],
                    'size_bytes'         => $result['size_bytes'],
                    'size_formatted'     => $result['size_formatted'],
                    'format'             => $result['format'],
                    'preview_url'        => '/media.php?token=' . $result['video_token'],
                    'download_url'       => '/api/download.php?token=' . $result['video_token'],
                    'thumbnail_url'      => $result['thumbnail_token'] !== null
                        ? ('/media.php?token=' . $result['thumbnail_token'])
                        : null,
                    'audio_page_url'     => '/reel-audio?url=' . rawurlencode($result['canonical_url']),
                ],
            ]);
        } catch (DownloadException $e) {
            DownloadLog::record('video', $domain, 'failed', $e->errorCode . ': ' . $e->getMessage());
            Response::json([
                'ok'    => false,
                'code'  => $this->publicErrorCode($e),
                'error' => $this->publicErrorMessage($e),
            ], $e->httpStatus);
        } catch (\Throwable $e) {
            Logger::error('Unexpected error in fetchVideo', ['message' => $e->getMessage()]);
            DownloadLog::record('video', $domain, 'failed', 'INTERNAL_ERROR');
            Response::json([
                'ok'    => false,
                'code'  => 'INTERNAL_ERROR',
                'error' => 'An unexpected error occurred while processing the Reel. Please try again later.',
            ], 500);
        }
    }

    public function fetchAudio(): void
    {
        $this->prepareApi();
        $payload = $this->readJsonBody();
        $rawUrl = is_string($payload['url'] ?? null) ? trim($payload['url']) : '';
        $bitrate = isset($payload['bitrate']) && is_numeric($payload['bitrate']) ? (int) $payload['bitrate'] : null;
        $domain = UrlValidator::extractDomain($rawUrl);

        try {
            $service = new AudioExtractor();
            $result = $service->extractAudio($rawUrl, $bitrate);

            DownloadLog::record('audio', 'instagram.com', 'success');

            Response::json([
                'ok'   => true,
                'data' => [
                    'type'               => 'audio',
                    'shortcode'          => $result['shortcode'],
                    'canonical_url'      => $result['canonical_url'],
                    'title'              => $result['title'],
                    'author'             => $result['author'],
                    'duration'           => $result['duration'],
                    'duration_formatted' => $result['duration_formatted'],
                    'bitrate_kbps'       => $result['bitrate_kbps'],
                    'sample_rate'        => $result['sample_rate'],
                    'channels'           => $result['channels'],
                    'size_bytes'         => $result['size_bytes'],
                    'size_formatted'     => $result['size_formatted'],
                    'format'             => $result['format'],
                    'preview_url'        => '/media.php?token=' . $result['audio_token'],
                    'download_url'       => '/api/download.php?token=' . $result['audio_token'],
                    'thumbnail_url'      => $result['thumbnail_token'] !== null
                        ? ('/media.php?token=' . $result['thumbnail_token'])
                        : null,
                    'video_page_url'     => '/?url=' . rawurlencode($result['canonical_url']),
                ],
            ]);
        } catch (DownloadException $e) {
            DownloadLog::record('audio', $domain, 'failed', $e->errorCode . ': ' . $e->getMessage());
            Response::json([
                'ok'    => false,
                'code'  => $this->publicErrorCode($e),
                'error' => $this->publicErrorMessage($e),
            ], $e->httpStatus);
        } catch (\Throwable $e) {
            Logger::error('Unexpected error in fetchAudio', ['message' => $e->getMessage()]);
            DownloadLog::record('audio', $domain, 'failed', 'INTERNAL_ERROR');
            Response::json([
                'ok'    => false,
                'code'  => 'INTERNAL_ERROR',
                'error' => 'An unexpected error occurred while extracting audio. Please try again later.',
            ], 500);
        }
    }

    public function serveMedia(bool $asAttachment): void
    {
        Security::sendSecurityHeaders(false);
        Security::startSession(false);

        $token = isset($_GET['token']) && is_string($_GET['token']) ? trim($_GET['token']) : '';
        $item = TempFileManager::resolve($token, true);
        if ($item === null) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Media link expired or unavailable. Please fetch the Reel again.';
            exit;
        }

        // Release PHP session lock before streaming binary bytes so concurrent requests never block
        session_write_close();
        TempFileManager::stream($item, $asAttachment);
    }

    private function prepareApi(): void
    {
        Security::sendSecurityHeaders(false);
        Security::startSession(false);
        MaintenanceMiddleware::handle(true);

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
            Response::json(['ok' => false, 'code' => 'METHOD_NOT_ALLOWED', 'error' => 'Method not allowed.'], 405);
        }

        CsrfMiddleware::verifyApi('public_api');

        $limit = max(3, Env::int('API_RATE_LIMIT_PER_MINUTE', 20));
        $rl = RateLimiter::hit('public_api', Security::ipHash('api'), $limit, 60);
        if (!$rl['allowed']) {
            header('Retry-After: ' . (string) $rl['retry_after']);
            Response::json([
                'ok'    => false,
                'code'  => 'RATE_LIMITED',
                'error' => 'Too many requests. Please wait ' . $rl['retry_after'] . ' seconds before trying again.',
            ], 429);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function readJsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if (is_string($raw) && trim($raw) !== '') {
            if (strlen($raw) > 16384) {
                Response::json(['ok' => false, 'code' => 'PAYLOAD_TOO_LARGE', 'error' => 'Request payload too large.'], 413);
            }
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return $_POST;
    }

    /**
     * Map internal error codes to generic public codes so DevTools/Network
     * never reveals backend components (while full codes remain in admin logs).
     */
    private function publicErrorCode(DownloadException $e): string
    {
        return match ($e->errorCode) {
            'INVALID_URL', 'PRIVATE_CONTENT', 'NOT_FOUND', 'RESTRICTED',
            'FILE_TOO_LARGE', 'UNSUPPORTED', 'BUSY', 'TIMEOUT' => $e->errorCode,
            'API_NOT_CONFIGURED', 'FFMPEG_UNAVAILABLE' => 'SERVICE_UNAVAILABLE',
            'PROVIDER_RATE_LIMIT', 'RATE_LIMITED'      => 'RATE_LIMITED',
            default                                    => 'SERVICE_ERROR',
        };
    }

    /**
     * Return a clean, user-friendly error message for public visitors while
     * keeping full technical diagnostics restricted to admin logs.
     */
    private function publicErrorMessage(DownloadException $e): string
    {
        $raw = $e->getMessage();
        $lower = strtolower($raw);

        return match ($e->errorCode) {
            'INVALID_URL' => (str_contains($lower, 'outbound') || str_contains($lower, 'port '))
                ? 'Please enter a valid public Instagram Reel URL.'
                : $raw,
            'API_NOT_CONFIGURED' => 'Reel downloads are currently being set up. Please try again shortly.',
            'FFMPEG_UNAVAILABLE' => 'Audio conversion is temporarily unavailable. Please try again shortly.',
            'PRIVATE_CONTENT'    => 'This Reel belongs to a private account. Only public Reels are supported.',
            'NOT_FOUND'          => 'This Reel could not be found. It may have been deleted or made private.',
            'RESTRICTED'         => 'This Reel is restricted and cannot be downloaded.',
            'FILE_TOO_LARGE'     => 'This Reel exceeds the maximum allowed file size.',
            'UNSUPPORTED'        => str_contains($lower, 'audio track')
                ? 'This Reel does not contain an audio track to extract.'
                : 'This link does not contain a supported public Reel.',
            'BUSY'               => 'The service is busy right now. Please try again in a few seconds.',
            'TIMEOUT'            => 'The request timed out. Please try again shortly.',
            'PROVIDER_RATE_LIMIT', 'RATE_LIMITED' => 'Too many requests right now. Please wait a moment and try again.',
            'EXTRACTION_FAILED'  => str_contains($lower, 'timed out')
                ? 'Audio conversion timed out. Please try a shorter Reel.'
                : 'Could not extract audio from this Reel. Please try again later.',
            default              => 'Unable to process this Reel right now. Please try again in a moment.',
        };
    }
}
