<?php
/**
 * Services/AttachmentAnalyzer.php
 * Validation serveur des pièces justificatives (extension, type MIME réel, taille, nom)
 * et contrôle automatisé d'aide à la décision (pièces manquantes, informations détectables,
 * détection d'anomalies). Ne déclare jamais un document authentique automatiquement.
 */

declare(strict_types=1);

class AttachmentAnalyzer
{
    public const MAX_FILE_SIZE = 5242880; // 5 Mo

    /** Extensions autorisées => types MIME réels attendus. */
    private const ALLOWED_MIMES = [
        'pdf'  => ['application/pdf'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
    ];

    /**
     * Valide un fichier issu de $_FILES côté serveur avant tout stockage.
     *
     * @return array{
     *   ok: bool,
     *   error: ?string,
     *   original_name: string,
     *   extension: string,
     *   mime_type: string,
     *   size: int,
     *   tmp_name: string
     * }
     */
    public static function validateUpload(array $file): array
    {
        $emptyResult = static fn (string $error, string $name = ''): array => [
            'ok' => false,
            'error' => $error,
            'original_name' => $name,
            'extension' => '',
            'mime_type' => '',
            'size' => 0,
            'tmp_name' => '',
        ];

        $errCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        $rawName = is_string($file['name'] ?? null) ? $file['name'] : '';
        $displayName = self::sanitizeDisplayName($rawName);

        if ($errCode !== UPLOAD_ERR_OK) {
            return $emptyResult(self::uploadErrorMessage($errCode, $displayName), $displayName);
        }

        $tmpName = is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '';
        if ($tmpName === '' || !is_file($tmpName)) {
            return $emptyResult('Fichier temporaire introuvable après l’envoi.', $displayName);
        }

        // Contrôle strict du nom de fichier (pas de traversée de chemin ni caractères de contrôle).
        if ($rawName === '' || str_contains($rawName, "\0") || preg_match('/[\x00-\x1F\x7F]/', $rawName) === 1) {
            return $emptyResult('Nom de fichier invalide (caractères interdits).', $displayName);
        }
        if (str_contains($rawName, '/') || str_contains($rawName, '\\') || str_contains($rawName, '..')) {
            return $emptyResult('Nom de fichier refusé : chemin non autorisé.', $displayName);
        }
        if (mb_strlen($displayName, 'UTF-8') < 1 || mb_strlen($displayName, 'UTF-8') > 180) {
            return $emptyResult('Le nom du fichier doit contenir entre 1 et 180 caractères.', $displayName);
        }
        if (preg_match('/\.(php|phtml|phar|exe|bat|cmd|sh|js|html|htm|svg)\./i', $displayName) === 1) {
            return $emptyResult('Nom de fichier suspect (double extension interdite) : « ' . $displayName . ' ».', $displayName);
        }

        $ext = strtolower(pathinfo($displayName, PATHINFO_EXTENSION));
        if ($ext === '' || !array_key_exists($ext, self::ALLOWED_MIMES)) {
            return $emptyResult(
                'Format non autorisé pour « ' . $displayName . ' ». Formats acceptés : PDF, JPG, JPEG, PNG.',
                $displayName
            );
        }

        $size = filesize($tmpName);
        if ($size === false || $size <= 0) {
            return $emptyResult('Le fichier « ' . $displayName . ' » est vide (0 octet).', $displayName);
        }
        if ($size > self::MAX_FILE_SIZE) {
            return $emptyResult(
                'Le fichier « ' . $displayName . ' » dépasse la taille maximale autorisée de 5 Mo.',
                $displayName
            );
        }

        // Vérification du type MIME réel via l'extension fileinfo (jamais $_FILES['type']).
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $realMime = (string) $finfo->file($tmpName);
        if (!in_array($realMime, self::ALLOWED_MIMES[$ext], true)) {
            return $emptyResult(
                'Incohérence de format pour « ' . $displayName . ' » : extension .' . $ext
                . ' mais contenu réel détecté « ' . ($realMime !== '' ? $realMime : 'inconnu') . ' ».',
                $displayName
            );
        }

        // Contrôle de la signature binaire réelle.
        if ($ext === 'pdf') {
            $fh = @fopen($tmpName, 'rb');
            $head = $fh ? fread($fh, 5) : '';
            if ($fh) {
                fclose($fh);
            }
            if ($head !== '%PDF-') {
                return $emptyResult('Signature PDF invalide pour « ' . $displayName . ' ».', $displayName);
            }
        } else {
            $imgInfo = @getimagesize($tmpName);
            $expectedImgType = $ext === 'png' ? IMAGETYPE_PNG : IMAGETYPE_JPEG;
            if ($imgInfo === false || (int) ($imgInfo[2] ?? 0) !== $expectedImgType) {
                return $emptyResult('Contenu image corrompu ou incohérent pour « ' . $displayName . ' ».', $displayName);
            }
        }

        return [
            'ok' => true,
            'error' => null,
            'original_name' => $displayName,
            'extension' => $ext,
            'mime_type' => $realMime,
            'size' => (int) $size,
            'tmp_name' => $tmpName,
        ];
    }

    /**
     * Analyse technique d'un fichier stocké afin de détecter les anomalies et
     * la présence des informations obligatoires lorsqu'elles sont contrôlables.
     *
     * @return array{check_status: string, check_summary: string, check_details: string}
     */
    public static function analyzeStoredFile(
        string $fullPath,
        string $extension,
        string $requirementLabel,
        string $citizenName = ''
    ): array {
        if (!is_file($fullPath)) {
            return [
                'check_status' => 'invalide',
                'check_summary' => 'Fichier introuvable sur le serveur lors du contrôle.',
                'check_details' => 'Veuillez téléverser de nouveau la pièce justificative.',
            ];
        }

        if (in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
            return self::analyzeImage($fullPath);
        }

        return self::analyzePdf($fullPath, $requirementLabel, $citizenName);
    }

    /**
     * Découpe le champ texte required_documents d'un type de document en liste propre.
     * @return string[]
     */
    public static function parseRequirements(string $rawRequiredDocuments): array
    {
        $lines = preg_split('/\R/u', $rawRequiredDocuments, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $result = [];
        foreach ($lines as $line) {
            $clean = trim($line);
            if ($clean !== '') {
                $result[] = $clean;
            }
        }
        return $result;
    }

    /**
     * Évalue la complétude et les anomalies de l'ensemble du dossier.
     *
     * @param string[]                  $requiredList
     * @param DocumentAttachmentModel[] $attachments
     * @return array{
     *   missing: string[],
     *   provided: string[],
     *   invalid_count: int,
     *   incomplete_count: int,
     *   manual_review_count: int,
     *   ok_count: int,
     *   overall_status: string,
     *   overall_label: string,
     *   overall_badge_class: string,
     *   summary_message: string
     * }
     */
    public static function summarizeRequestDossier(array $requiredList, array $attachments): array
    {
        $validByRequirement = [];
        $invalidCount = 0;
        $incompleteCount = 0;
        $manualReviewCount = 0;
        $okCount = 0;

        foreach ($attachments as $att) {
            $status = $att->getCheckStatus();
            if ($status === 'invalide') {
                $invalidCount++;
            } elseif ($status === 'incomplet') {
                $incompleteCount++;
            } elseif ($status === 'verification_humaine') {
                $manualReviewCount++;
            } else {
                $okCount++;
            }

            if ($status !== 'invalide') {
                $validByRequirement[self::normalize($att->getRequirementLabel())] = true;
            }
        }

        $missing = [];
        $provided = [];
        foreach ($requiredList as $req) {
            if (isset($validByRequirement[self::normalize($req)])) {
                $provided[] = $req;
            } else {
                $missing[] = $req;
            }
        }

        if ($attachments === [] && $requiredList !== []) {
            $overallStatus = 'missing';
            $overallLabel = 'Aucune pièce déposée';
            $badgeClass = 'cf-badge--request-complement_requis';
            $summary = 'Toutes les pièces justificatives obligatoires sont encore manquantes (' . count($missing) . ').';
        } elseif ($invalidCount > 0) {
            $overallStatus = 'invalid';
            $overallLabel = 'Fichier(s) invalide(s) détecté(s)';
            $badgeClass = 'cf-badge--request-rejetee';
            $summary = $invalidCount . ' pièce(s) invalide(s) détectée(s). Remplacez les fichiers signalés.';
        } elseif ($missing !== []) {
            $overallStatus = 'missing';
            $overallLabel = 'Pièces obligatoires manquantes';
            $badgeClass = 'cf-badge--request-complement_requis';
            $summary = count($missing) . ' pièce(s) obligatoire(s) manquante(s) : ' . implode(', ', $missing) . '.';
        } elseif ($incompleteCount > 0) {
            $overallStatus = 'incomplete';
            $overallLabel = 'Dossier incomplet / à vérifier';
            $badgeClass = 'cf-badge--request-complement_requis';
            $summary = $incompleteCount . ' pièce(s) nécessitent un complément ou une vérification des informations.';
        } elseif ($manualReviewCount > 0) {
            $overallStatus = 'manual_review';
            $overallLabel = 'Vérification humaine requise';
            $badgeClass = 'cf-badge--agent';
            $summary = 'Les pièces obligatoires sont présentes ; une vérification humaine par l’agent reste nécessaire.';
        } elseif ($requiredList === [] && $attachments === []) {
            $overallStatus = 'no_requirements';
            $overallLabel = 'Aucune pièce requise';
            $badgeClass = 'cf-badge--neutral';
            $summary = 'Aucune pièce justificative obligatoire n’est configurée pour ce type de document.';
        } else {
            $overallStatus = 'technical_ok';
            $overallLabel = 'Contrôle technique conforme (à vérifier)';
            $badgeClass = 'cf-badge--citoyen';
            $summary = 'Toutes les pièces obligatoires ont passé les contrôles techniques. Validation finale réservée à l’agent.';
        }

        return [
            'missing' => $missing,
            'provided' => $provided,
            'invalid_count' => $invalidCount,
            'incomplete_count' => $incompleteCount,
            'manual_review_count' => $manualReviewCount,
            'ok_count' => $okCount,
            'overall_status' => $overallStatus,
            'overall_label' => $overallLabel,
            'overall_badge_class' => $badgeClass,
            'summary_message' => $summary,
        ];
    }

    /** @return array{check_status: string, check_summary: string, check_details: string} */
    private static function analyzeImage(string $fullPath): array
    {
        $info = @getimagesize($fullPath);
        if ($info === false) {
            return [
                'check_status' => 'invalide',
                'check_summary' => 'Image illisible ou corrompue.',
                'check_details' => 'Le fichier ne peut pas être décodé comme une image valide.',
            ];
        }

        $width = (int) ($info[0] ?? 0);
        $height = (int) ($info[1] ?? 0);
        $size = (int) (filesize($fullPath) ?: 0);

        if ($width < 300 || $height < 300) {
            return [
                'check_status' => 'invalide',
                'check_summary' => "Résolution trop faible ({$width}×{$height} px, minimum conseillé 300×300 px).",
                'check_details' => 'Le document risque d’être illisible pour l’agent. Veuillez déposer une photo ou un scan plus net.',
            ];
        }

        if ($size < 5120) {
            return [
                'check_status' => 'incomplet',
                'check_summary' => "Image très légère ({$size} octets, {$width}×{$height} px) — risque de contenu incomplet.",
                'check_details' => 'Vérifiez que l’image contient bien l’intégralité du justificatif demandé avant traitement par l’agent.',
            ];
        }

        return [
            'check_status' => 'verification_humaine',
            'check_summary' => "Image techniquement valide ({$width}×{$height} px) — vérification humaine requise.",
            'check_details' => 'Le texte d’une image n’étant pas extrait automatiquement, l’agent doit contrôler visuellement les mentions obligatoires et l’authenticité.',
        ];
    }

    /** @return array{check_status: string, check_summary: string, check_details: string} */
    private static function analyzePdf(string $fullPath, string $requirementLabel, string $citizenName): array
    {
        $raw = @file_get_contents($fullPath);
        if ($raw === false || !str_starts_with($raw, '%PDF-')) {
            return [
                'check_status' => 'invalide',
                'check_summary' => 'En-tête PDF invalide.',
                'check_details' => 'Le fichier ne respecte pas la structure d’un document PDF.',
            ];
        }

        if (!str_contains($raw, '%%EOF')) {
            return [
                'check_status' => 'invalide',
                'check_summary' => 'Fichier PDF tronqué ou corrompu (marqueur de fin absent).',
                'check_details' => 'Exportez à nouveau votre document PDF avant de le déposer.',
            ];
        }

        if (preg_match('/\/Encrypt\b/', $raw) === 1) {
            return [
                'check_status' => 'verification_humaine',
                'check_summary' => 'PDF chiffré ou protégé par mot de passe — vérification humaine requise.',
                'check_details' => 'Le contenu protégé ne peut pas être contrôlé automatiquement.',
            ];
        }

        $extractedText = self::extractPdfText($raw);
        $hasImages = preg_match('/\/Subtype\s*\/Image\b/', $raw) === 1;
        $printableLen = mb_strlen(trim(preg_replace('/\s+/', ' ', $extractedText) ?? ''), 'UTF-8');

        if ($printableLen < 15) {
            if ($hasImages) {
                return [
                    'check_status' => 'verification_humaine',
                    'check_summary' => 'PDF scanné (image sans texte extractible) — vérification humaine requise.',
                    'check_details' => 'Aucune couche texte détectée dans ce PDF ; l’agent devra vérifier visuellement les informations obligatoires.',
                ];
            }
            return [
                'check_status' => 'invalide',
                'check_summary' => 'Document PDF vide ou sans contenu exploitable.',
                'check_details' => 'Ni texte ni image exploitable n’a été détecté dans ce fichier PDF.',
            ];
        }

        // Vérification heuristique des informations obligatoires dans le texte extrait.
        $normalizedText = self::normalize($extractedText);
        $normalizedReq = self::normalize($requirementLabel);
        $missingHints = [];

        $hasNumberOrDate = preg_match('/\b\d{4,}\b|\d{1,2}[\/\-.]\d{1,2}[\/\-.]\d{2,4}/', $extractedText) === 1;
        if (!$hasNumberOrDate) {
            $missingHints[] = 'aucune date ou référence numérique détectée';
        }

        if (str_contains($normalizedReq, 'identite') || str_contains($normalizedReq, 'cin') || str_contains($normalizedReq, 'passeport')) {
            if (preg_match('/\b\d{8}\b/', $extractedText) !== 1 && !str_contains($normalizedText, 'identite') && !str_contains($normalizedText, 'cin') && !str_contains($normalizedText, 'passeport')) {
                $missingHints[] = 'numéro de pièce d’identité (8 chiffres) ou mention d’identité non détecté';
            }
        } elseif (str_contains($normalizedReq, 'facture') || str_contains($normalizedReq, 'electricite') || str_contains($normalizedReq, 'eau')) {
            if (!preg_match('/\b(facture|steg|sonede|eau|electricite|adresse|montant|total|tnd|dt)\b/', $normalizedText)) {
                $missingHints[] = 'mentions de facturation (fournisseur, adresse ou montant) non détectées';
            }
        } elseif (str_contains($normalizedReq, 'contrat') || str_contains($normalizedReq, 'location') || str_contains($normalizedReq, 'propriete')) {
            if (!preg_match('/\b(contrat|location|bail|propriete|adresse|locataire|bailleur|signature)\b/', $normalizedText)) {
                $missingHints[] = 'mentions contractuelles ou d’adresse non détectées';
            }
        } elseif (str_contains($normalizedReq, 'naissance') || str_contains($normalizedReq, 'famille') || str_contains($normalizedReq, 'acte')) {
            if (!preg_match('/\b(naissance|acte|etat civil|famille|commune|municipalite|ne|nee)\b/', $normalizedText)) {
                $missingHints[] = 'mentions d’état civil non détectées';
            }
        }

        if ($missingHints !== []) {
            return [
                'check_status' => 'incomplet',
                'check_summary' => 'Informations attendues non détectées : ' . implode(' ; ', $missingHints) . '.',
                'check_details' => 'Contrôle automatisé sur le texte du PDF : vérifiez que le document correspond bien à « '
                    . $requirementLabel . ' » et contient toutes les mentions obligatoires. Vérification humaine requise.',
            ];
        }

        $nameMatched = false;
        foreach (preg_split('/\s+/', self::normalize($citizenName), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            if (mb_strlen($part, 'UTF-8') >= 3 && str_contains($normalizedText, $part)) {
                $nameMatched = true;
                break;
            }
        }
        $details = 'Format PDF valide et informations textuelles de base détectées.';
        if (!$nameMatched && $citizenName !== '') {
            $details .= ' Remarque : le nom du demandeur n’apparaît pas explicitement dans le texte extrait (à contrôler par l’agent).';
        }
        $details .= ' Aide technique uniquement : ne prouve pas l’authenticité du document.';

        return [
            'check_status' => 'valide_technique',
            'check_summary' => 'Contrôle technique conforme (mentions de base détectées) — vérification par l’agent requise.',
            'check_details' => $details,
        ];
    }

    /** Extrait le texte lisible des flux PDF (compressés FlateDecode ou bruts). */
    private static function extractPdfText(string $pdfBytes): string
    {
        $chunks = [];
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdfBytes, $matches)) {
            foreach ($matches[1] as $rawStream) {
                $decoded = @gzuncompress($rawStream);
                $stream = is_string($decoded) ? $decoded : $rawStream;

                if (preg_match_all('/\((([^()\\\\]|\\\\.)*)\)\s*Tj/s', $stream, $tj)) {
                    foreach ($tj[1] as $str) {
                        $chunks[] = self::unescapePdfString($str);
                    }
                }
                if (preg_match_all('/\[(.*?)\]\s*TJ/s', $stream, $tjArr)) {
                    foreach ($tjArr[1] as $inner) {
                        if (preg_match_all('/\((([^()\\\\]|\\\\.)*)\)/s', $inner, $parts)) {
                            $chunks[] = implode('', array_map([self::class, 'unescapePdfString'], $parts[1]));
                        }
                    }
                }
            }
        }
        return implode(' ', $chunks);
    }

    private static function unescapePdfString(string $s): string
    {
        $s = str_replace(['\\(', '\\)', '\\\\', '\\r', '\\n', '\\t'], ['(', ')', '\\', "\r", "\n", "\t"], $s);
        if (!mb_check_encoding($s, 'UTF-8')) {
            $converted = @iconv('Windows-1252', 'UTF-8//IGNORE', $s);
            if (is_string($converted)) {
                $s = $converted;
            }
        }
        return $s;
    }

    private static function sanitizeDisplayName(string $raw): string
    {
        $base = basename(str_replace(['\\', '/'], '/', $raw));
        return trim(preg_replace('/\s+/', ' ', $base) ?? '');
    }

    private static function normalize(string $text): string
    {
        $lower = mb_strtolower(trim($text), 'UTF-8');
        $trans = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $lower);
        $ascii = is_string($trans) ? $trans : $lower;
        return preg_replace('/[^a-z0-9]+/', ' ', $ascii) ?? $ascii;
    }

    private static function uploadErrorMessage(int $code, string $name): string
    {
        $label = $name !== '' ? '« ' . $name . ' » : ' : '';
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => $label . 'le fichier dépasse la taille maximale autorisée (5 Mo).',
            UPLOAD_ERR_PARTIAL => $label . 'envoi incomplet du fichier. Veuillez réessayer.',
            UPLOAD_ERR_NO_FILE => 'Aucun fichier sélectionné.',
            default => $label . 'erreur technique lors du téléversement (code ' . $code . ').',
        };
    }
}
