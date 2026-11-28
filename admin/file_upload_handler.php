<?php
/**
 * Gestionnaire d'upload de fichiers pour l'admin
 * Permet l'upload de documents (PDF, Excel, Word)
 */

class FileUploadHandler {
    private $upload_dir = '';
    private $max_file_size = 50 * 1024 * 1024; // 50MB
    private $allowed_extensions = ['pdf', 'xlsx', 'xls', 'docx', 'doc', 'zip'];
    private $base_url = '/public/documents/uploads';

    public function __construct() {
        $this->upload_dir = dirname(__DIR__) . '/public/documents/uploads';
        // Créer le répertoire s'il n'existe pas
        if (!is_dir($this->upload_dir)) {
            @mkdir($this->upload_dir, 0755, true);
        }
    }

    /**
     * Limite reelle d'upload du serveur (min de upload_max_filesize et post_max_size)
     */
    public static function iniToBytes($value) {
        $value = trim((string) $value);
        if ($value === '') return 0;
        $unit = strtolower(substr($value, -1));
        $number = (float) $value;
        switch ($unit) {
            case 'g': $number *= 1024;
            case 'm': $number *= 1024;
            case 'k': $number *= 1024;
        }
        return (int) $number;
    }

    public static function serverLimitBytes() {
        $limits = array_filter([
            self::iniToBytes(ini_get('upload_max_filesize')),
            self::iniToBytes(ini_get('post_max_size')),
        ]);
        return $limits ? min($limits) : 0;
    }

    public function maxBytes() {
        $server = self::serverLimitBytes();
        return $server > 0 ? min($server, $this->max_file_size) : $this->max_file_size;
    }

    public function uploadDirIsWritable() {
        return is_dir($this->upload_dir) && is_writable($this->upload_dir);
    }

    public function getUploadDir() {
        return $this->upload_dir;
    }

    /**
     * Traiter l'upload d'un fichier document
     * 
     * @param array $file Le fichier depuis $_FILES
     * @return array ['success' => bool, 'url' => string, 'filename' => string, 'error' => string]
     */
    public function handleUpload($file) {
        // Vérifier les erreurs d'upload EN PREMIER (sinon un fichier trop gros passe inapercu)
        $errorCode = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($errorCode !== UPLOAD_ERR_OK) {
            return ['success' => false, 'error' => $this->getUploadError($errorCode)];
        }

        // Vérifier si le fichier a été uploadé
        if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return ['success' => false, 'error' => 'Aucun fichier uploadé'];
        }

        // Vérifier la taille du fichier
        if ($file['size'] > $this->maxBytes()) {
            return ['success' => false, 'error' => 'Le fichier dépasse la taille limite de ' . self::formatFileSize($this->maxBytes())];
        }

        // Vérifier le dossier de destination
        if (!$this->uploadDirIsWritable()) {
            return ['success' => false, 'error' => 'Le dossier public/documents/uploads n\'existe pas ou n\'est pas accessible en écriture sur le serveur (droits 755 requis).'];
        }

        // Vérifier l'extension
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $this->allowed_extensions)) {
            return ['success' => false, 'error' => 'Type de fichier non autorisé. Extensions acceptées: ' . implode(', ', $this->allowed_extensions)];
        }

        // Générer un nom de fichier unique et sûr
        $filename = $this->generateUniqueFilename($ext);
        $filepath = $this->upload_dir . '/' . $filename;

        // Vérifier le type MIME selon l'extension
        if (!$this->contentMatchesExtension($file['tmp_name'], $ext)) {
            return ['success' => false, 'error' => 'Le fichier n\'est pas un ' . strtoupper($ext) . ' valide'];
        }

        // Déplacer le fichier
        if (!move_uploaded_file($file['tmp_name'], $filepath)) {
            return ['success' => false, 'error' => 'Erreur lors de l\'upload du fichier'];
        }

        // Retourner l'URL relative
        $relative_path = $this->base_url . '/' . $filename;
        return [
            'success' => true,
            'url' => $relative_path,
            'filename' => pathinfo($file['name'], PATHINFO_FILENAME),
            'size' => $file['size']
        ];
    }

    /**
     * Verifie le contenu reel du fichier (signature + MIME si finfo est disponible)
     */
    private function contentMatchesExtension($path, $ext) {
        $head = (string) @file_get_contents($path, false, null, 0, 1024);

        // Signatures binaires : fiables meme si l'extension fileinfo est absente
        $isPdf = strpos($head, '%PDF') !== false;
        $isZip = strncmp($head, "PK\x03\x04", 4) === 0;          // docx, xlsx, zip
        $isOle = strncmp($head, "\xD0\xCF\x11\xE0", 4) === 0;   // doc, xls

        switch ($ext) {
            case 'pdf':
                return $isPdf;
            case 'docx':
            case 'xlsx':
            case 'zip':
                return $isZip;
            case 'doc':
            case 'xls':
                if ($isOle) return true;
                break;
        }

        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = $finfo ? finfo_file($finfo, $path) : '';
            if ($finfo) finfo_close($finfo);
            $allowed = [
                'xls' => ['application/vnd.ms-excel', 'application/x-msexcel', 'application/octet-stream', 'application/CDFV2'],
                'doc' => ['application/msword', 'application/x-msword', 'application/octet-stream', 'application/CDFV2'],
            ];
            return isset($allowed[$ext]) && in_array($mime, $allowed[$ext], true);
        }

        return false;
    }

    /**
     * Supprimer un fichier uploadé
     */
    public function deleteFile($file_url) {
        // Vérifier si c'est un fichier uploadé
        if (strpos($file_url, '/public/documents/uploads') === false) {
            return ['success' => false, 'error' => 'Impossible de supprimer ce fichier'];
        }

        // Construire le chemin local
        $relative = '/public/documents/uploads/' . basename(parse_url($file_url, PHP_URL_PATH));
        $local_path = $this->upload_dir . '/' . basename($relative);

        if (file_exists($local_path) && is_file($local_path)) {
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
            UPLOAD_ERR_INI_SIZE => 'Le fichier dépasse la limite du serveur (' . ini_get('upload_max_filesize') . '). Réduisez le PDF ou augmentez upload_max_filesize dans hPanel > PHP.',
            UPLOAD_ERR_FORM_SIZE => 'Le fichier dépasse la limite du formulaire',
            UPLOAD_ERR_PARTIAL => 'L\'upload a été interrompu',
            UPLOAD_ERR_NO_FILE => 'Aucun fichier n\'a été uploadé',
            UPLOAD_ERR_NO_TMP_DIR => 'Dossier temporaire manquant',
            UPLOAD_ERR_CANT_WRITE => 'Impossible d\'écrire le fichier',
            UPLOAD_ERR_EXTENSION => 'Upload interrompu par une extension PHP'
        ];

        return $errors[$code] ?? 'Erreur d\'upload inconnue';
    }

    /**
     * Obtenir l'extension d'une URL de fichier
     */
    public static function getFileExtension($file_url) {
        return strtolower(pathinfo($file_url, PATHINFO_EXTENSION));
    }

    /**
     * Formater la taille du fichier
     */
    public static function formatFileSize($bytes) {
        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= (1 << (10 * $pow));

        return round($bytes, 2) . ' ' . $units[$pow];
    }
}
?>
