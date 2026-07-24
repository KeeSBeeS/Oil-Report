<?php
declare(strict_types=1);

namespace App\Core;

final class View
{
    /** Escape helper - use e() in every template. */
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function render(string $template, array $data = [], string $title = ''): void
    {
        $file = APP_PATH . '/Views/' . str_replace('..', '', $template) . '.php';
        if (!is_file($file)) {
            http_response_code(500);
            echo 'View not found: ' . self::e($template);
            return;
        }

        $data['title']  = $title !== '' ? $title : Config::get('app.name');
        $data['flash']  = Session::takeFlash();
        $data['_view']  = $file;

        extract($data, EXTR_SKIP);

        ob_start();
        require $file;
        $content = (string) ob_get_clean();

        require APP_PATH . '/Views/layouts/main.php';
    }

    /** Render without the chrome (used for print/PDF views). */
    public static function renderBare(string $template, array $data = []): string
    {
        $file = APP_PATH . '/Views/' . str_replace('..', '', $template) . '.php';
        if (!is_file($file)) {
            return '';
        }
        extract($data, EXTR_SKIP);
        ob_start();
        require $file;
        return (string) ob_get_clean();
    }
}

/** Global shorthand available in every template. */
function e(mixed $v): string
{
    return View::e($v);
}
