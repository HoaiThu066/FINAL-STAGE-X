<?php
namespace App\Controllers;

/**
 * Base controller providing helper methods for rendering views and
 * redirecting.  Each controller should extend this class.
 */
class BaseController
{
    /**
     * Render a view file within the `app/views` directory.  Variables
     * provided in the associative array `$data` become available to
     * the included view script.  Header and footer are included
     * automatically through the view partials.
     *
     * @param string $view  Relative path (without .php)
     * @param array  $data  Variables passed to view
     */
    protected function render(string $view, array $data = []): void
    {
        extract($data);
        include __DIR__ . '/../views/partials/header.php';
        include __DIR__ . '/../views/' . $view . '.php';
        include __DIR__ . '/../views/partials/footer.php';
    }

    /**
     * Redirect to a given URL relative to BASE_URL.
     *
     * @param string $path
     */
    protected function redirect(string $path): void
    {
        header('Location: ' . BASE_URL . $path);
        exit;
    }
}