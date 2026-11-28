<?php
class PageController {
    private function renderHtmlPage($file, $title) {
        $source = file_get_contents($file);
        $extraHead = '';

        if (preg_match('#<style>(.*?)</style>#s', $source, $styleMatch)) {
            $extraHead = '<style>' . $styleMatch[1] . '</style>';
        }

        $content = '';
        if (preg_match('#<body\b[^>]*>(.*)</body>#is', $source, $bodyMatch)) {
            $content = $bodyMatch[1];
            $content = preg_replace('#<nav class="navbar navbar-expand-lg">.*?</nav>#s', '', $content, 1);
            $content = preg_replace('#<footer class="main-footer">.*?</footer>#s', '', $content, 1);
        }

        require __DIR__ . '/../views/layout.php';
    }

    public function index() {
        require_once __DIR__ . '/../views/home.php';
    }

    public function about() {
        require_once __DIR__ . '/../views/about.php';
    }

    public function realisations() {
        require_once __DIR__ . '/../../config/database.php';
        require_once __DIR__ . '/../models/ContentItem.php';
        
        $contentModel = new ContentItem();
        $realisations = $contentModel->getAllByType('realisation');
        $realisationsAutres = $contentModel->getAllByType('realisation_autre');
        
        require_once __DIR__ . '/../views/realisations.php';
    }

    public function realisations_dgda() {
        require_once __DIR__ . '/../../config/database.php';
        require_once __DIR__ . '/../models/ContentItem.php';
        
        $contentModel = new ContentItem();
        $realisations = $contentModel->getAllByType('realisation_dgda');
        
        require_once __DIR__ . '/../views/realisations_dgda.php';
    }

    public function realisations_dgrad() {
        require_once __DIR__ . '/../../config/database.php';
        require_once __DIR__ . '/../models/ContentItem.php';
        
        $contentModel = new ContentItem();
        $realisations = $contentModel->getAllByType('realisation_dgrad');
        
        require_once __DIR__ . '/../views/realisations_dgrad.php';
    }

    public function realisationsBranche($slug) {
        require_once __DIR__ . '/../../config/database.php';
        require_once __DIR__ . '/../models/ContentItem.php';
        require_once __DIR__ . '/../models/Branch.php';

        $branch = (new Branch())->findBySlug($slug);
        if (!$branch) {
            http_response_code(404);
            $title = 'Page introuvable - Ministere des Finances';
            $content = '<div class="container py-5 text-center"><h1 class="fw-bold">Page introuvable</h1><p>Cette branche n\'existe pas ou n\'est pas publiee.</p><a class="btn btn-primary" href="/realisations">Voir les réalisations</a></div>';
            require __DIR__ . '/../views/layout.php';
            return;
        }

        $realisations = (new ContentItem())->getAllByType(Branch::contentType($branch['slug']));
        require_once __DIR__ . '/../views/realisations_branche.php';
    }

    public function documents() {
        $staticView = __DIR__ . '/../../documents.html';
        if (is_file($staticView)) {
            $this->renderHtmlPage($staticView, 'Documents - Ministere des Finances');
            return;
        }

        $title = 'Documents - Ministere des Finances';
        ob_start();
        ?>

        <section class="hero-section">
            <div class="container">
                <h1>DOCUMENTS</h1>
                <p>Documents officiels et publications</p>
                <div class="hero-divider"></div>
            </div>
        </section>

        <div class="content-wrapper">
            <div class="container">
                <p>Page Documents en developpement.</p>
            </div>
        </div>

        <?php
        $content = ob_get_clean();
        require_once __DIR__ . '/../views/layout.php';
    }

    public function contact() {
        require_once __DIR__ . '/../models/ContactMessage.php';
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            [$ok, $msg] = (new ContactMessage())->submit($_POST);
            $_SESSION['contact_flash'] = [
                'ok' => $ok,
                'message' => $msg,
                'old' => $ok ? [] : array_intersect_key($_POST, array_flip(['name', 'email', 'subject', 'message'])),
            ];
            header('Location: /contact#formulaire', true, 303);
            exit;
        }

        $contactFlash = $_SESSION['contact_flash'] ?? null;
        unset($_SESSION['contact_flash']);
        $contactOld = $contactFlash['old'] ?? [];
        $contactSubjects = ContactMessage::SUBJECTS;
        require_once __DIR__ . '/../views/contact.php';
    }
}
?>
