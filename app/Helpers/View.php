<?php

declare(strict_types=1);

namespace ReelZy\Helpers;

final class View
{
    /**
     * @param array<string, mixed> $data
     */
    public static function render(string $template, array $data = [], ?string $layout = null): void
    {
        $content = self::capture($template, $data);
        if ($layout !== null) {
            $data['content'] = $content;
            echo self::capture('layouts/' . $layout, $data);
            return;
        }
        echo $content;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function capture(string $template, array $data = []): string
    {
        $clean = str_replace(['..', "\0", '\\'], ['', '', '/'], ltrim($template, '/'));
        $file = REELZY_ROOT . '/app/Views/' . $clean . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException('View template not found: ' . $clean);
        }

        extract($data, EXTR_SKIP);
        ob_start();
        require $file;
        $output = ob_get_clean();
        return is_string($output) ? $output : '';
    }
}
