<?php
require_once __DIR__ . '/../app/bootstrap.php';
/**
 * Gestionnaire d'upload d'images pour l'admin
 */

class ImageUploadHandler {
    private $upload_dir = __DIR__ . '/../public/images/uploads';
    private $max_file_size = 5 * 1024 * 1024; // 5MB
    private $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    private $base_url = '/public/images/uploads';

    public function __construct() {
        // Créer le répertoire s'il n'existe pas
        if (!is_dir($this->upload_dir)) {
            mkdir($this->upload_dir, 0755, true);
        }
        // Chemin canonique : evite les URL du type /admin/../public/... en base
        $this->upload_dir = realpath($this->upload_dir) ?: $this->upload_dir;
    }

    /**
     * Traiter l'upload d'un fichier image
     * 
     * @param array $file Le fichier depuis $_FILES
     * @return array ['success' => bool, 'url' => string, 'error' => string]
     */
    public function handleUpload($file) {
        // Vérifier si le fichier a été uploadé
        if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return ['success' => false, 'error' => 'Aucun fichier uploadé'];
        }

        // Vérifier les erreurs d'upload
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['success' => false, 'error' => $this->getUploadError($file['error'])];
        }

        // Vérifier la taille du fichier
        if ($file['size'] > $this->max_file_size) {
            return ['success' => false, 'error' => 'Le fichier dépasse la taille limite de 5MB'];
        }

        // Verifier l'extension declaree
        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $this->allowed_extensions, true)) {
            return ['success' => false, 'error' => 'Type de fichier non autorisé. Extensions acceptées: ' . implode(', ', $this->allowed_extensions)];
        }

        // Verifier le contenu reel (type MIME detecte + structure d'image valide)
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime_type = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        $mime_to_ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
        if (!isset($mime_to_ext[$mime_type])) {
            return ['success' => false, 'error' => 'Le fichier n\'est pas une image valide'];
        }

        $info = @getimagesize($file['tmp_name']);
        if ($info === false || ($info[0] ?? 0) < 1 || ($info[1] ?? 0) < 1 || ($info[0] * $info[1]) > 50000000) {
            return ['success' => false, 'error' => 'Image corrompue ou dimensions invalides'];
        }

        // Refuser une image qui contient du code (polyglotte image/PHP)
        $head = (string) @file_get_contents($file['tmp_name'], false, null, 0, 1024 * 1024);
        if (preg_match('/<\?php|<\?=|<script|__halt_compiler/i', $head)) {
            Security::log('upload-rejected', ['reason' => 'embedded-code', 'name' => mb_substr((string) $file['name'], 0, 100)]);
            return ['success' => false, 'error' => 'Le fichier n\'est pas une image valide'];
        }

        // L'extension finale vient du contenu reel, jamais du nom envoye
        $filename = $this->generateUniqueFilename($mime_to_ext[$mime_type]);
        $filepath = $this->upload_dir . '/' . $filename;

        // Déplacer le fichier
        if (!move_uploaded_file($file['tmp_name'], $filepath)) {
            return ['success' => false, 'error' => 'Erreur lors de l\'upload du fichier'];
        }
        @chmod($filepath, 0644);
        Cache::flush();

        // Retourner l'URL relative
        $relative_path = str_replace('\\', '/', substr($filepath, strlen(dirname(__DIR__))));
        return ['success' => true, 'url' => $relative_path];
    }

    /**
     * Supprimer une image uploadée
     */
    public function deleteImage($image_url) {
        // Vérifier si c'est une image uploadée (contient /public/images/uploads)
        if (strpos($image_url, '/public/images/uploads') === false) {
            return ['success' => false, 'error' => 'Impossible de supprimer cette image'];
        }

        // Construire le chemin local et verifier qu'il reste DANS le dossier d'upload
        $local_path = realpath(dirname(__DIR__) . '/' . ltrim(parse_url((string) $image_url, PHP_URL_PATH) ?? '', '/'));
        $base = realpath($this->upload_dir);

        if ($local_path === false || $base === false || !str_starts_with($local_path, $base . DIRECTORY_SEPARATOR)) {
            Security::log('delete-rejected', ['path' => mb_substr((string) $image_url, 0, 200)]);
            return ['success' => false, 'error' => 'Impossible de supprimer cette image'];
        }

        if (is_file($local_path)) {
            if (unlink($local_path)) {
                return ['success' => true];
            }
            return ['success' => false, 'error' => 'Erreur lors de la suppression du fichier'];
        }

        return ['success' => false, 'error' => 'Fichier non trouvé'];
    }

    /**
     * Générer un nom de fichier unique
     */
    private function generateUniqueFilename($ext) {
        $filename = bin2hex(random_bytes(16)) . '.' . $ext;
        
        // Vérifier que le fichier n'existe pas déjà
        while (file_exists($this->upload_dir . '/' . $filename)) {
            $filename = bin2hex(random_bytes(16)) . '.' . $ext;
        }

        return $filename;
    }

    /**
     * Obtenir le message d'erreur d'upload
     */
    private function getUploadError($code) {
        $errors = [
            UPLOAD_ERR_INI_SIZE => 'Le fichier dépasse la limite du serveur',
            UPLOAD_ERR_FORM_SIZE => 'Le fichier dépasse la limite du formulaire',
            UPLOAD_ERR_PARTIAL => 'L\'upload a été interrompu',
            UPLOAD_ERR_NO_FILE => 'Aucun fichier n\'a été uploadé',
            UPLOAD_ERR_NO_TMP_DIR => 'Dossier temporaire manquant',
            UPLOAD_ERR_CANT_WRITE => 'Impossible d\'écrire le fichier',
            UPLOAD_ERR_EXTENSION => 'Upload interrompu par une extension PHP'
        ];

        return $errors[$code] ?? 'Erreur d\'upload inconnue';
    }
}
?>
