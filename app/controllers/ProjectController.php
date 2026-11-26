<?php
require_once __DIR__ . '/../models/Project.php';

class ProjectController {
    private const PER_PAGE = 3;

    private function normalizeStatus(string $status): string {
        $status = mb_strtolower(trim($status));
        return str_replace(['é', 'è', 'ê'], 'e', $status);
    }

    private function projectMatchesStatus(array $project, string $status): bool {
        return $this->normalizeStatus((string) ($project['status'] ?? '')) === $this->normalizeStatus($status);
    }

    private $projectModel;

    public function __construct() {
        $this->projectModel = new Project();
    }

    public function index() {
        $this->renderListing($this->projectModel->getAllProjects(), false);
    }

    public function show($id) {
        $project = $this->projectModel->getProjectById((int) $id);
        if (!$project) {
            Security::abort(404, 'Activité introuvable');
        }
        require_once __DIR__ . '/../views/activite_detail.php';
    }

    public function filter() {
        $status = Security::text($_GET['status'] ?? '', 50) ?: null;
        $category = Security::text($_GET['category'] ?? '', 100) ?: null;
        $search = Security::text($_GET['search'] ?? '', 100) ?: null;

        $projects = $this->projectModel->getAllProjects();

        if ($status) {
            $projects = array_values(array_filter($projects, function ($p) use ($status) {
                return $this->projectMatchesStatus($p, $status);
            }));
        }

        if ($category) {
            $projects = array_values(array_filter($projects, function ($p) use ($category) {
                return $p['category'] === $category;
            }));
        }

        if ($search) {
            $search = trim((string) $search);
            $projects = array_values(array_filter($projects, function ($p) use ($search) {
                return stripos($p['title'], $search) !== false
                    || stripos($p['description'], $search) !== false;
            }));
        }

        $this->renderListing($projects, true);
    }

    private function renderListing(array $projects, bool $isFilter): void {
        $page = Security::int($_GET['page'] ?? 1, 1, 10000);
        $totalItems = count($projects);
        $totalPages = max(1, (int) ceil($totalItems / self::PER_PAGE));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * self::PER_PAGE;

        $projectsPage = array_slice($projects, $offset, self::PER_PAGE);

        $queryParams = array_filter([
            'search' => Security::text($_GET['search'] ?? '', 100),
            'category' => Security::text($_GET['category'] ?? '', 100),
            'status' => Security::text($_GET['status'] ?? '', 50),
        ], function ($value) {
            return $value !== null && $value !== '';
        });

        $paginationBase = $isFilter ? '/activites/filter' : '/activites';
        $paginationUrl = function (int $targetPage) use ($paginationBase, $queryParams): string {
            $params = $queryParams;
            if ($targetPage > 1) {
                $params['page'] = $targetPage;
            }
            $query = http_build_query($params);

            return $query === '' ? $paginationBase : $paginationBase . '?' . $query;
        };

        require_once __DIR__ . '/../views/activite_new.php';
    }
}
?>