<?php
// Simple MVC Router

require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/config/database.php';

function serveStaticPage($file) {
    $path = __DIR__ . '/' . $file;
    if (is_file($path)) {
        readfile($path);
        exit;
    }

    Security::abort(404);
}

function loadPageController() {
    $controllerPath = __DIR__ . '/app/controllers/PageController.php';
    if (is_file($controllerPath)) {
        require_once $controllerPath;
        return true;
    }

    return false;
}

$request = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/');
$basePath = '/'; // Adjust if needed

// Remove base path
if (strpos($request, $basePath) === 0) {
    $request = substr($request, strlen($basePath));
}

$request = trim($request, '/');
$parts = explode('/', $request);

$controller = $parts[0] ?? 'project';
$action = $parts[1] ?? 'index';
$id = $parts[2] ?? null;

if ($request === '' || $request === 'index.php' || $request === 'index.html') {
    $controller = '';
    $action = 'index';
}

switch ($controller) {
    case '':
        require_once __DIR__ . '/app/controllers/PageController.php';
        $controllerObj = new PageController();
        $controllerObj->index();
        break;
    case 'projects':
        $redirectPath = '/activites';
        if ($action === 'filter') {
            $redirectPath .= '/filter';
        } elseif (ctype_digit((string) $action)) {
            $redirectPath .= '/' . (int) $action;
        }
        $queryString = $_SERVER['QUERY_STRING'] ?? '';
        if ($queryString !== '') {
            $redirectPath .= '?' . $queryString;
        }
        header('Location: ' . $redirectPath, true, 301);
        exit;
    case 'activites':
        require_once __DIR__ . '/app/controllers/ProjectController.php';
        $controllerObj = new ProjectController();
        if ($action === 'filter') {
            $controllerObj->filter();
        } elseif (ctype_digit((string) $action)) {
            $controllerObj->show((int) $action);
        } else {
            $controllerObj->index();
        }
        break;
    case 'activite':
        require_once __DIR__ . '/app/controllers/ProjectController.php';
        $controllerObj = new ProjectController();
        if ($action === 'filter') {
            $controllerObj->filter();
        } elseif (ctype_digit((string) $action)) {
            $controllerObj->show((int) $action);
        } else {
            $controllerObj->index();
        }
        break;
    case 'admin':
        // Admin routes
        require_once __DIR__ . '/admin/index.php';
        break;
    case 'about':
        if (loadPageController()) {
            $controllerObj = new PageController();
            $controllerObj->about();
        } else {
            serveStaticPage('about.html');
        }
        break;
    case 'realisations':
        if (loadPageController()) {
            $controllerObj = new PageController();
            $controllerObj->realisations();
        } else {
            serveStaticPage('realisations.html');
        }
        break;
    case 'realisations-dgda':
        if (loadPageController()) {
            $controllerObj = new PageController();
            $controllerObj->realisations_dgda();
        } else {
            Security::abort(404);
        }
        break;
    case 'realisations-dgrad':
        if (loadPageController()) {
            $controllerObj = new PageController();
            $controllerObj->realisations_dgrad();
        } else {
            require_once __DIR__ . '/realisations-dgrad.php';
        }
        break;
    case 'documents':
        if (loadPageController()) {
            $controllerObj = new PageController();
            $controllerObj->documents();
        } else {
            serveStaticPage('documents.html');
        }
        break;
    case 'contact':
        require_once __DIR__ . '/app/controllers/PageController.php';
        $controllerObj = new PageController();
        $controllerObj->contact();
        break;
    default:
        Security::abort(404);
        break;
}
?>
