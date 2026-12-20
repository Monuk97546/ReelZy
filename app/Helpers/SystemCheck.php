<?php

declare(strict_types=1);

namespace ReelZy\Helpers;

final class SystemCheck
{
    /** @var array<string, mixed>|null */
    private static ?array $ffmpegCache = null;
    /** @var array<string, array{available: bool, binary: string, command: string[], python: string, bundled: bool, version: string, reason: string}> */
    private static array $ytdlpCache = [];
    /** @var string[]|null */
    private static ?array $pythonCache = null;

    public static function canRunProcesses(): bool
    {
        if (!function_exists('proc_open')) {
            return false;
        }
        $disabled = array_map('trim', explode(',', strtolower((string) ini_get('disable_functions'))));
        return !in_array('proc_open', $disabled, true);
    }

    /**
     * Build a child-process environment preserving OS variables (LD_LIBRARY_PATH, PREFIX,
     * HOME, SSL_CERT_FILE, etc.) while ensuring the binary's directory and standard bin dirs
     * are on PATH so zipapp scripts (e.g. `#!/usr/bin/env python3`) resolve cleanly.
     *
     * @return array<string, string>|null
     */
    public static function buildProcessEnv(string $binaryPath): ?array
    {
        $env = getenv();
        if (!is_array($env)) {
            return null;
        }
        $binDir = dirname($binaryPath);
        $currentPath = (string) ($env['PATH'] ?? $env['Path'] ?? '');
        $parts = $currentPath !== '' ? explode(PATH_SEPARATOR, $currentPath) : [];
        $extras = [$binDir];
        if (PHP_OS_FAMILY !== 'Windows') {
            $extras[] = '/usr/local/bin';
            $extras[] = '/usr/bin';
            $extras[] = '/bin';
        }
        foreach (array_reverse($extras) as $dir) {
            if ($dir !== '' && $dir !== '.' && !in_array($dir, $parts, true)) {
                array_unshift($parts, $dir);
            }
        }
        $env['PATH'] = implode(PATH_SEPARATOR, $parts);
        $env['NO_COLOR'] = '1';
        return $env;
    }

    /**
     * Find available Python 3 executable candidates (including Termux's $PREFIX/bin).
     *
     * @return string[]
     */
    private static function detectPythonCandidates(): array
    {
        if (self::$pythonCache !== null) {
            return self::$pythonCache;
        }

        $dirs = [];
        if (defined('PHP_BINARY') && PHP_BINARY !== '') {
            $dirs[] = dirname(PHP_BINARY);
        }
        $prefix = trim((string) (getenv('PREFIX') ?: ''));
        if ($prefix !== '') {
            $dirs[] = rtrim($prefix, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'bin';
        }
        $pathEnv = (string) (getenv('PATH') ?: (PHP_OS_FAMILY === 'Windows' ? '' : '/usr/local/bin:/usr/bin:/bin'));
        foreach (explode(PATH_SEPARATOR, $pathEnv) as $dir) {
            if ($dir !== '') {
                $dirs[] = rtrim($dir, DIRECTORY_SEPARATOR);
            }
        }
        if (PHP_OS_FAMILY !== 'Windows') {
            $dirs[] = '/data/data/com.termux/files/usr/bin';
            $dirs[] = '/usr/local/bin';
            $dirs[] = '/usr/bin';
            $dirs[] = '/opt/homebrew/bin';
            $dirs[] = '/bin';
        }
        $dirs = array_values(array_unique(array_filter($dirs)));

        $names = PHP_OS_FAMILY === 'Windows' ? ['python3.exe', 'python.exe'] : ['python3', 'python'];
        $raw = [];
        $envPy = trim(Env::get('PYTHON_PATH', ''));
        if ($envPy !== '') {
            $raw[] = $envPy;
        }
        foreach ($names as $name) {
            foreach ($dirs as $dir) {
                $raw[] = $dir . DIRECTORY_SEPARATOR . $name;
            }
        }

        $found = [];
        $seenReal = [];
        foreach (array_unique($raw) as $cand) {
            if (preg_match('/[\x00-\x1F\x7F]/', $cand) === 1) {
                continue;
            }
            if (!@is_file($cand) || !@is_executable($cand)) {
                continue;
            }
            if (PHP_OS_FAMILY === 'Windows' && (int) @filesize($cand) === 0) {
                continue;
            }
            $real = @realpath($cand) ?: $cand;
            if (isset($seenReal[$real])) {
                continue;
            }
            $seenReal[$real] = true;
            $found[] = $cand;
        }

        self::$pythonCache = $found;
        return $found;
    }

    private static function isPythonScript(string $path): bool
    {
        $fp = @fopen($path, 'rb');
        if ($fp === false) {
            return false;
        }
        $head = fread($fp, 64);
        fclose($fp);
        if (!is_string($head) || $head === '') {
            return false;
        }
        if (str_starts_with($head, "PK\x03\x04")) {
            return true;
        }
        if (str_starts_with($head, '#!')) {
            $firstLine = strtolower(strtok($head, "\r\n") ?: '');
            return str_contains($firstLine, 'python');
        }
        return false;
    }

    /**
     * Detect yt-dlp (preferring bundled bin/yt-dlp or system binary) without invoking a shell.
     * Runs Python zipapps directly via `python3 <file>` so Termux (no /usr/bin/env) and `noexec`
     * storage (/sdcard/...) work cleanly without chmod +x or termux-fix-shebang.
     * Caches successful detection for 5 minutes per (binary path, mtime, command).
     *
     * @return array{available: bool, binary: string, command: string[], python: string, bundled: bool, version: string, reason: string}
     */
    public static function detectYtDlp(string $configuredPath = '', bool $fresh = false): array
    {
        $configuredPath = trim($configuredPath);
        if (!$fresh && isset(self::$ytdlpCache[$configuredPath])) {
            return self::$ytdlpCache[$configuredPath];
        }

        $result = [
            'available' => false,
            'binary'    => '',
            'command'   => [],
            'python'    => '',
            'bundled'   => false,
            'version'   => '',
            'reason'    => '',
        ];

        if (!self::canRunProcesses()) {
            $result['reason'] = 'PHP proc_open() is disabled on this server (common on restricted shared hosting). yt-dlp requires proc_open() — use a VPS/localhost/Termux or switch to an API provider.';
            self::$ytdlpCache[$configuredPath] = $result;
            return $result;
        }

        if ($fresh) {
            self::$pythonCache = null;
        }

        $binName = PHP_OS_FAMILY === 'Windows' ? 'yt-dlp.exe' : 'yt-dlp';
        $bundledPath = defined('REELZY_ROOT') ? (REELZY_ROOT . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'yt-dlp') : '';
        $bundledReal = ($bundledPath !== '' && @is_file($bundledPath)) ? (@realpath($bundledPath) ?: $bundledPath) : '';
        $envPath = trim(Env::get('YTDLP_PATH', ''));

        $candidates = [];
        if ($configuredPath !== '') {
            // Honor explicit admin UI override strictly so typos surface immediately
            $candidates[] = $configuredPath;
        } else {
            // 1. Optional YTDLP_PATH override in config/env.php (falls back if stale/missing)
            if ($envPath !== '') {
                $candidates[] = $envPath;
            }
            // 2. Bundled ready-to-use yt-dlp zipapp inside ReelZy/bin/yt-dlp
            if ($bundledPath !== '') {
                $candidates[] = $bundledPath;
            }
            // 3. Same directory as PHP binary (covers Termux $PREFIX/bin automatically)
            if (defined('PHP_BINARY') && PHP_BINARY !== '') {
                $candidates[] = rtrim(dirname(PHP_BINARY), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $binName;
            }
            // 4. Same directory as FFMPEG_PATH if configured
            $ffEnv = trim(Env::get('FFMPEG_PATH', ''));
            if ($ffEnv !== '') {
                $candidates[] = rtrim(dirname($ffEnv), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $binName;
            }
            // 5. System PATH and common locations
            $prefix = trim((string) (getenv('PREFIX') ?: ''));
            if ($prefix !== '') {
                $candidates[] = rtrim($prefix, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . $binName;
            }
            $pathEnv = (string) (getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin');
            foreach (explode(PATH_SEPARATOR, $pathEnv) as $dir) {
                if ($dir !== '') {
                    $candidates[] = rtrim($dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $binName;
                }
            }
            if (PHP_OS_FAMILY !== 'Windows') {
                $home = (string) (getenv('HOME') ?: '');
                if ($home !== '') {
                    $candidates[] = rtrim($home, '/') . '/.local/bin/yt-dlp';
                }
                $candidates[] = '/usr/local/bin/yt-dlp';
                $candidates[] = '/usr/bin/yt-dlp';
                $candidates[] = '/opt/homebrew/bin/yt-dlp';
                $candidates[] = '/data/data/com.termux/files/usr/bin/yt-dlp';
                $candidates[] = '/data/data/com.termux/files/home/.local/bin/yt-dlp';
            }
        }
        $candidates = array_values(array_unique(array_filter($candidates)));

        $lockDir = defined('REELZY_ROOT') ? \ReelZy\Services\RateLimiter::lockDir() : '';
        $cacheFile = $lockDir !== '' ? ($lockDir . '/ytdlp_check.json') : '';
        $cached = (!$fresh && $cacheFile !== '' && is_file($cacheFile))
            ? json_decode((string) @file_get_contents($cacheFile), true)
            : null;

        $seenReal = [];
        $missingPythonBin = '';
        $failedBin = '';
        $pyCandidates = null;

        foreach ($candidates as $bin) {
            if (preg_match('/[\x00-\x1F\x7F]/', $bin) === 1) {
                continue;
            }
            if (!@is_file($bin) || !@is_readable($bin)) {
                continue;
            }
            $real = @realpath($bin) ?: $bin;
            if (isset($seenReal[$real])) {
                continue;
            }
            $seenReal[$real] = true;

            $mtime = (int) (@filemtime($bin) ?: 0);
            $isBundled = ($bundledReal !== '' && $real === $bundledReal);

            // Fast disk-cache hit (only when cached launcher executable still exists)
            if (is_array($cached)
                && ($cached['binary'] ?? '') === $bin
                && (int) ($cached['mtime'] ?? -1) === $mtime
                && (time() - (int) ($cached['checked_at'] ?? 0)) < 300
                && !empty($cached['available'])
                && is_array($cached['command'] ?? null)
                && $cached['command'] !== []
                && is_string($cached['command'][0] ?? null)
                && @is_file($cached['command'][0])
                && @is_executable($cached['command'][0])
            ) {
                $cmdArr = array_values(array_map('strval', $cached['command']));
                $result['available'] = true;
                $result['binary'] = $bin;
                $result['command'] = $cmdArr;
                $result['python'] = count($cmdArr) > 1 ? $cmdArr[0] : '';
                $result['bundled'] = $isBundled;
                $result['version'] = (string) ($cached['version'] ?? '');
                self::$ytdlpCache[$configuredPath] = $result;
                return $result;
            }

            $isPy = self::isPythonScript($bin);
            $cmdOptions = [];
            if ($isPy) {
                if ($pyCandidates === null) {
                    $pyCandidates = self::detectPythonCandidates();
                }
                foreach ($pyCandidates as $py) {
                    $cmdOptions[] = [$py, $bin];
                }
                if (@is_executable($bin)) {
                    $cmdOptions[] = [$bin];
                }
            } elseif (@is_executable($bin)) {
                $cmdOptions[] = [$bin];
            }

            if ($cmdOptions === []) {
                if ($isPy && $missingPythonBin === '') {
                    $missingPythonBin = $bin;
                }
                continue;
            }

            foreach ($cmdOptions as $prefix) {
                $verOut = self::runQuick(array_merge($prefix, ['--version']), 10, self::buildProcessEnv($prefix[0]));
                $verLine = $verOut !== null ? trim(strtok($verOut, "\r\n") ?: '') : '';
                if ($verLine !== '' && preg_match('/^\d{4}\.\d{1,2}\.\d{1,2}(?:[.\w-]+)?$/', $verLine) === 1) {
                    $result['available'] = true;
                    $result['binary'] = $bin;
                    $result['command'] = $prefix;
                    $result['python'] = count($prefix) > 1 ? $prefix[0] : '';
                    $result['bundled'] = $isBundled;
                    $result['version'] = $verLine;

                    if ($cacheFile !== '' && is_dir(dirname($cacheFile))) {
                        $payload = json_encode([
                            'binary'     => $bin,
                            'command'    => $prefix,
                            'bundled'    => $isBundled,
                            'mtime'      => $mtime,
                            'available'  => true,
                            'version'    => $verLine,
                            'checked_at' => time(),
                        ], JSON_UNESCAPED_SLASHES) ?: '{}';
                        if (@file_put_contents($cacheFile, $payload, LOCK_EX) === false) {
                            @file_put_contents($cacheFile, $payload);
                        }
                    }

                    self::$ytdlpCache[$configuredPath] = $result;
                    return $result;
                }
            }

            if ($failedBin === '') {
                $failedBin = $bin;
            }
        }

        if ($fresh && $cacheFile !== '' && is_file($cacheFile)) {
            @unlink($cacheFile);
        }

        if ($missingPythonBin !== '') {
            $label = ($bundledReal !== '' && (@realpath($missingPythonBin) ?: $missingPythonBin) === $bundledReal)
                ? 'Built-in yt-dlp (bin/yt-dlp) is ready'
                : ('yt-dlp was found at ' . $missingPythonBin);
            $result['reason'] = $label . ', but Python 3 was not found. Install Python 3 once (Termux: pkg install -y python ffmpeg · Ubuntu/Debian: sudo apt install -y python3 ffmpeg) and click Test Connection.';
        } elseif ($failedBin !== '') {
            $result['reason'] = 'yt-dlp was found at ' . $failedBin . ' but could not be executed cleanly (ensure Python 3 is installed and working, e.g. `pkg install -y python` in Termux).';
        } elseif ($configuredPath !== '') {
            $result['reason'] = 'Configured yt-dlp binary (' . $configuredPath . ') was not found or is not executable.';
        } elseif ($envPath !== '') {
            $result['reason'] = 'yt-dlp binary was not found (checked YTDLP_PATH: ' . $envPath . ', bundled bin/yt-dlp, PATH, and standard locations).';
        } else {
            $result['reason'] = 'yt-dlp binary was not detected. Ensure bin/yt-dlp is present (or enter a custom yt-dlp path below).';
        }

        self::$ytdlpCache[$configuredPath] = $result;
        return $result;
    }

    /**
     * Detect FFmpeg binary, version, and libmp3lame encoder availability without invoking a shell.
     *
     * @return array{available: bool, binary: string, version: string, has_mp3: bool, ffprobe: string, reason: string}
     */
    public static function detectFfmpeg(string $configuredPath = '', bool $fresh = false): array
    {
        if (!$fresh && self::$ffmpegCache !== null && $configuredPath === '') {
            return self::$ffmpegCache;
        }

        $result = [
            'available' => false,
            'binary'    => '',
            'version'   => '',
            'has_mp3'   => false,
            'ffprobe'   => '',
            'reason'    => '',
        ];

        if (!self::canRunProcesses()) {
            $result['reason'] = 'PHP proc_open() is disabled on this server (common on restricted shared hosting). Audio extraction requires proc_open() and FFmpeg.';
            return $result;
        }

        $candidates = [];
        $envPath = trim(Env::get('FFMPEG_PATH', ''));
        if ($configuredPath !== '') {
            $candidates[] = trim($configuredPath);
        }
        if ($envPath !== '') {
            $candidates[] = $envPath;
        }
        if (defined('PHP_BINARY') && PHP_BINARY !== '') {
            $candidates[] = rtrim(dirname(PHP_BINARY), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'ffmpeg';
        }

        // Standard locations & PATH lookup
        $pathEnv = (string) (getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin');
        foreach (explode(PATH_SEPARATOR, $pathEnv) as $dir) {
            if ($dir !== '') {
                $candidates[] = rtrim($dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'ffmpeg';
            }
        }
        $candidates = array_merge($candidates, [
            '/usr/bin/ffmpeg',
            '/usr/local/bin/ffmpeg',
            '/opt/homebrew/bin/ffmpeg',
            '/data/data/com.termux/files/usr/bin/ffmpeg',
        ]);
        $candidates = array_values(array_unique(array_filter($candidates)));

        $foundBin = '';
        foreach ($candidates as $bin) {
            if (!preg_match('#^[A-Za-z0-9._/\\:-]+$#', $bin)) {
                continue;
            }
            if (@is_file($bin) && @is_executable($bin)) {
                $foundBin = $bin;
                break;
            }
        }

        if ($foundBin === '') {
            $result['reason'] = $configuredPath !== ''
                ? 'Configured FFmpeg binary was not found or is not executable.'
                : 'FFmpeg binary was not detected on this server. Install FFmpeg or specify its full path in Admin → Settings.';
            if ($configuredPath === '') {
                self::$ffmpegCache = $result;
            }
            return $result;
        }

        $ffEnv = self::buildProcessEnv($foundBin);
        $verOut = self::runQuick([$foundBin, '-version'], 10, $ffEnv);
        if ($verOut === null || !preg_match('/ffmpeg version\s+([^\s]+)/i', $verOut, $m)) {
            $result['reason'] = 'FFmpeg binary was found at ' . $foundBin . ' but could not be executed cleanly.';
            if ($configuredPath === '') {
                self::$ffmpegCache = $result;
            }
            return $result;
        }

        $result['available'] = true;
        $result['binary'] = $foundBin;
        $result['version'] = $m[1];

        $encOut = self::runQuick([$foundBin, '-hide_banner', '-encoders'], 10, $ffEnv);
        $result['has_mp3'] = $encOut !== null && (str_contains($encOut, 'libmp3lame') || str_contains($encOut, 'libshine'));
        if (!$result['has_mp3']) {
            $result['reason'] = 'FFmpeg is installed, but the MP3 encoder (libmp3lame) was not detected.';
        }

        // Check sibling ffprobe
        $siblingProbe = dirname($foundBin) . DIRECTORY_SEPARATOR . 'ffprobe';
        if (@is_file($siblingProbe) && @is_executable($siblingProbe)) {
            $result['ffprobe'] = $siblingProbe;
        }

        if ($configuredPath === '') {
            self::$ffmpegCache = $result;
        }
        return $result;
    }

    /**
     * @param string[] $cmd
     * @param array<string, string>|null $env
     */
    private static function runQuick(array $cmd, int $timeoutSeconds, ?array $env = null): ?string
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = @proc_open($cmd, $descriptors, $pipes, null, $env);
        if (!is_resource($proc)) {
            return null;
        }
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $deadline = microtime(true) + $timeoutSeconds;
        while (microtime(true) < $deadline) {
            $chunk = fread($pipes[1], 8192);
            if ($chunk !== false && $chunk !== '') {
                $stdout .= $chunk;
                if (strlen($stdout) > 262144) {
                    break;
                }
            }
            $status = proc_get_status($proc);
            if (!$status['running']) {
                $rest = stream_get_contents($pipes[1]);
                if (is_string($rest)) {
                    $stdout .= $rest;
                }
                break;
            }
            usleep(20000);
        }

        $status = proc_get_status($proc);
        if ($status['running']) {
            @proc_terminate($proc, 9);
        }
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
        return $stdout !== '' ? $stdout : null;
    }

    /**
     * Full hosting compatibility report for setup & admin settings.
     *
     * @return array<int, array{label: string, status: string, detail: string, required: bool}>
     */
    public static function fullReport(?string $ffmpegPath = '', ?string $ytdlpPath = ''): array
    {
        $phpOk = version_compare(PHP_VERSION, '8.2.0', '>=');
        $checks = [
            [
                'label'    => 'PHP Version (8.2+)',
                'status'   => $phpOk ? 'ok' : 'fail',
                'detail'   => 'PHP ' . PHP_VERSION . ' (' . PHP_SAPI . ')',
                'required' => true,
            ],
            [
                'label'    => 'PDO MySQL Extension',
                'status'   => (extension_loaded('pdo') && extension_loaded('pdo_mysql')) ? 'ok' : 'fail',
                'detail'   => extension_loaded('pdo_mysql') ? 'Loaded' : 'Missing pdo_mysql',
                'required' => true,
            ],
            [
                'label'    => 'cURL Extension',
                'status'   => extension_loaded('curl') ? 'ok' : 'fail',
                'detail'   => extension_loaded('curl') ? 'Loaded' : 'Missing curl',
                'required' => true,
            ],
            [
                'label'    => 'OpenSSL Extension',
                'status'   => extension_loaded('openssl') ? 'ok' : 'fail',
                'detail'   => extension_loaded('openssl') ? OPENSSL_VERSION_TEXT : 'Missing openssl',
                'required' => true,
            ],
            [
                'label'    => 'Multibyte String (mbstring)',
                'status'   => extension_loaded('mbstring') ? 'ok' : 'fail',
                'detail'   => extension_loaded('mbstring') ? 'Loaded' : 'Missing mbstring',
                'required' => true,
            ],
            [
                'label'    => 'Fileinfo Extension',
                'status'   => extension_loaded('fileinfo') ? 'ok' : 'warn',
                'detail'   => extension_loaded('fileinfo') ? 'Loaded' : 'Recommended for MIME verification',
                'required' => false,
            ],
            [
                'label'    => 'APP_KEY Encryption Key',
                'status'   => Crypto::hasKey() ? 'ok' : 'warn',
                'detail'   => Crypto::hasKey() ? 'Configured in config/env.php' : 'Set a 64-char hex APP_KEY in config/env.php before saving API keys',
                'required' => false,
            ],
        ];

        foreach (['storage/temp', 'storage/logs', 'storage/locks', 'public/uploads'] as $rel) {
            $dir = REELZY_ROOT . '/' . $rel;
            $writable = \ReelZy\Services\RateLimiter::isDirWritable($dir);
            if ($rel === 'storage/locks') {
                $hasFlock = $writable && \ReelZy\Services\RateLimiter::supportsFlock($dir);
                $active = \ReelZy\Services\RateLimiter::lockDir();
                if ($hasFlock) {
                    $status = 'ok';
                    $detail = 'Writable (file locking ready)';
                } elseif ($active !== $dir && \ReelZy\Services\RateLimiter::supportsFlock($active)) {
                    $status = 'warn';
                    $detail = ($writable ? 'Writable, but flock() unsupported on this folder' : 'Not writable')
                        . ' — automatically using ' . $active;
                } elseif ($writable || \ReelZy\Services\RateLimiter::isDirWritable($active)) {
                    $status = 'warn';
                    $detail = 'Writable (flock() unavailable; concurrency locking degraded)';
                } else {
                    $status = 'fail';
                    $detail = 'Directory missing or not writable';
                }
                $checks[] = [
                    'label'    => 'Writable: ' . $rel . '/',
                    'status'   => $status,
                    'detail'   => $detail,
                    'required' => false,
                ];
                continue;
            }
            if ($rel === 'storage/temp') {
                $active = \ReelZy\Services\TempFileManager::tempDir();
                if ($writable) {
                    $status = 'ok';
                    $detail = 'Writable';
                } elseif ($active !== $dir && \ReelZy\Services\RateLimiter::isDirWritable($active)) {
                    $status = 'warn';
                    $detail = 'Not writable — automatically using ' . $active;
                } else {
                    $status = 'fail';
                    $detail = 'Directory missing or not writable';
                }
                $checks[] = [
                    'label'    => 'Writable: ' . $rel . '/',
                    'status'   => $status,
                    'detail'   => $detail,
                    'required' => true,
                ];
                continue;
            }
            $checks[] = [
                'label'    => 'Writable: ' . $rel . '/',
                'status'   => $writable ? 'ok' : 'fail',
                'detail'   => $writable ? 'Writable' : 'Directory missing or not writable',
                'required' => true,
            ];
        }

        $yt = self::detectYtDlp($ytdlpPath ?? '', true);
        $checks[] = [
            'label'    => 'yt-dlp (Direct Reel Downloader)',
            'status'   => $yt['available'] ? 'ok' : 'warn',
            'detail'   => $yt['available']
                ? ('v' . $yt['version'] . ($yt['bundled'] ? ' (built-in bin/yt-dlp)' : (' · ' . $yt['binary'])))
                : $yt['reason'],
            'required' => false,
        ];

        $ff = self::detectFfmpeg($ffmpegPath ?? '', true);
        $checks[] = [
            'label'    => 'FFmpeg (MP3 Audio Extraction)',
            'status'   => ($ff['available'] && $ff['has_mp3']) ? 'ok' : 'warn',
            'detail'   => $ff['available']
                ? ('v' . $ff['version'] . ($ff['has_mp3'] ? ' · libmp3lame ready' : ' · libmp3lame missing'))
                : $ff['reason'],
            'required' => false,
        ];

        $checks[] = [
            'label'    => 'HTTPS Connection',
            'status'   => Security::isHttps() ? 'ok' : 'warn',
            'detail'   => Security::isHttps() ? 'Active' : 'HTTP detected (enable HTTPS before production deployment)',
            'required' => false,
        ];

        return $checks;
    }
}
