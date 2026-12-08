<?php
/**
 * Services/PdfGenerator.php
 * Générateur PDF 1.4 autonome pour les attestations numériques CITYFIX.
 * Produit un document A4 vectoriel intégrant le QR Code de vérification sans dépendance externe.
 */

declare(strict_types=1);

require_once __DIR__ . '/QrCodeGenerator.php';

class PdfGenerator
{
    private const PAGE_WIDTH  = 595.28; // A4 largeur en points
    private const PAGE_HEIGHT = 841.89; // A4 hauteur en points

    /**
     * Génère le binaire complet d'une attestation PDF pour une demande de document.
     *
     * @param array{
     *   reference: string,
     *   citizen_name: string,
     *   document_type: string,
     *   submitted_at: string,
     *   generated_at: string,
     *   verify_url: string
     * } $data
     */
    public static function buildAttestationPdf(array $data): string
    {
        $qrMatrix = QrCodeGenerator::generateMatrix($data['verify_url']);
        $stream = self::renderAttestationStream($data, $qrMatrix);

        $compressed = function_exists('gzcompress') ? gzcompress($stream, 6) : false;
        $useFlate = is_string($compressed);
        $streamData = $useFlate ? $compressed : $stream;
        $filterEntry = $useFlate ? '/Filter /FlateDecode ' : '';

        $objects = [];
        // 1: Catalog
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        // 2: Pages
        $objects[2] = "<< /Type /Pages /Kids [3 0 R] /Count 1 >>";
        // 3: Page A4
        $objects[3] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 "
            . self::num(self::PAGE_WIDTH) . ' ' . self::num(self::PAGE_HEIGHT)
            . "] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>";
        // 4: Helvetica normal (WinAnsiEncoding pour les accents français)
        $objects[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        // 5: Helvetica gras
        $objects[5] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";
        // 6: Flux de contenu
        $objects[6] = "<< /Length " . strlen($streamData) . " " . $filterEntry . ">>\nstream\n" . $streamData . "\nendstream";

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0 => 0];

        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 " . $count . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($id = 1; $id <= count($objects); $id++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }

        $pdf .= "trailer\n<< /Size " . $count . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n" . $xrefOffset . "\n%%EOF\n";

        return $pdf;
    }

    /**
     * Construit les commandes graphiques PDF de l'attestation.
     * @param array<int, array<int, bool>> $qrMatrix
     */
    private static function renderAttestationStream(array $data, array $qrMatrix): string
    {
        $out = '';

        // Bandeau supérieur bleu marine CITYFIX (#102A43)
        $out .= self::rectFill(0, 725, self::PAGE_WIDTH, 116.89, [0.063, 0.165, 0.263]);
        // Liseré vert CITYFIX (#16A34A)
        $out .= self::rectFill(0, 720, self::PAGE_WIDTH, 5, [0.086, 0.639, 0.290]);

        // En-tête CITYFIX
        $out .= self::text(48, 792, 'F2', 20, [1, 1, 1], 'CITYFIX');
        $out .= self::text(48, 770, 'F1', 10, [0.796, 0.835, 0.882], 'PLATEFORME DES SERVICES MUNICIPAUX - GESTION DES DOCUMENTS');
        $out .= self::text(48, 744, 'F2', 14, [0.525, 0.937, 0.675], 'ATTESTATION NUMERIQUE DE DEPOT');

        // Cadre de référence en haut à droite
        $out .= self::rectFill(355, 742, 192, 52, [0.090, 0.220, 0.353]);
        $out .= self::text(367, 776, 'F1', 8.5, [0.796, 0.835, 0.882], 'REFERENCE UNIQUE');
        $out .= self::text(367, 756, 'F2', 12, [1, 1, 1], $data['reference']);

        // Introduction
        $out .= self::text(48, 676, 'F2', 13, [0.063, 0.165, 0.263], 'Certificat d\'enregistrement de demande');
        $out .= self::text(48, 654, 'F1', 10.5, [0.278, 0.333, 0.412], 'La municipalite atteste que la demande de document administratif decrite ci-dessous a bien ete');
        $out .= self::text(48, 639, 'F1', 10.5, [0.278, 0.333, 0.412], 'enregistree sur la plateforme officielle CITYFIX. Conservez cette attestation pour le suivi.');

        // Carte d'informations principales
        $out .= self::rectFill(48, 430, 499.28, 184, [0.973, 0.980, 0.988]);
        $out .= self::rectStroke(48, 430, 499.28, 184, [0.796, 0.835, 0.882], 1.0);

        $rows = [
            ['Référence de la demande', $data['reference']],
            ['Nom du citoyen', $data['citizen_name']],
            ['Type de document demandé', $data['document_type']],
            ['Date de dépôt', $data['submitted_at']],
        ];

        $y = 580;
        foreach ($rows as $index => [$label, $value]) {
            if ($index > 0) {
                $out .= self::line(68, $y + 20, 527.28, $y + 20, [0.886, 0.910, 0.941], 0.7);
            }
            $out .= self::text(68, $y, 'F1', 9.5, [0.278, 0.333, 0.412], $label);
            foreach (self::wrapText($value, 54) as $lineIdx => $lineText) {
                $out .= self::text(230, $y - ($lineIdx * 13), 'F2', 11, [0.063, 0.165, 0.263], $lineText);
            }
            $y -= 42;
        }

        // Encadré QR Code de vérification
        $out .= self::rectFill(48, 195, 499.28, 200, [1, 1, 1]);
        $out .= self::rectStroke(48, 195, 499.28, 200, [0.086, 0.639, 0.290], 1.2);

        // Rendu vectoriel du QR Code à gauche dans l'encadré
        $qrCount = count($qrMatrix);
        $qrDrawSize = 144.0;
        $module = $qrDrawSize / $qrCount;
        $qrX = 72.0;
        $qrTopY = 367.0; // haut du QR code en coordonnées PDF

        $out .= "0.063 0.165 0.263 rg\n";
        for ($row = 0; $row < $qrCount; $row++) {
            for ($col = 0; $col < $qrCount; $col++) {
                if ($qrMatrix[$row][$col]) {
                    $rx = $qrX + $col * $module;
                    $ry = $qrTopY - ($row + 1) * $module;
                    $out .= self::num($rx) . ' ' . self::num($ry) . ' '
                        . self::num($module + 0.05) . ' ' . self::num($module + 0.05) . " re f\n";
                }
            }
        }

        // Texte explicatif du QR Code à droite
        $out .= self::text(242, 354, 'F2', 12, [0.063, 0.165, 0.263], 'Vérification d\'authenticité par QR Code');
        $out .= self::text(242, 333, 'F1', 9.8, [0.278, 0.333, 0.412], 'Scannez ce QR Code avec un smartphone ou ouvrez le lien');
        $out .= self::text(242, 319, 'F1', 9.8, [0.278, 0.333, 0.412], 'ci-dessous pour vérifier en temps réel que cette attestation');
        $out .= self::text(242, 305, 'F1', 9.8, [0.278, 0.333, 0.412], 'est officiellement enregistrée dans CITYFIX.');

        $out .= self::text(242, 279, 'F2', 8.5, [0.082, 0.502, 0.239], 'Lien de vérification publique :');
        $urlLines = self::wrapText($data['verify_url'], 52);
        $uy = 264;
        foreach (array_slice($urlLines, 0, 4) as $uLine) {
            $out .= self::text(242, $uy, 'F1', 7.8, [0.114, 0.306, 0.847], $uLine);
            $uy -= 11;
        }

        $out .= self::text(242, 212, 'F1', 8.5, [0.278, 0.333, 0.412], 'La page publique n\'affiche aucune donnée personnelle sensible.');

        // Pied de page
        $out .= self::line(48, 120, 547.28, 120, [0.886, 0.910, 0.941], 0.8);
        $out .= self::text(48, 98, 'F1', 8.5, [0.278, 0.333, 0.412], 'Attestation générée automatiquement par CITYFIX le ' . $data['generated_at'] . '.');
        $out .= self::text(48, 84, 'F1', 8.5, [0.278, 0.333, 0.412], 'Ce document atteste uniquement du dépôt de la demande ; la délivrance du document final dépend de l\'instruction.');

        return $out;
    }

    private static function text(float $x, float $y, string $font, float $size, array $rgb, string $text): string
    {
        $encoded = self::encodeWinAnsi($text);
        return sprintf(
            "BT /%s %s Tf %.3F %.3F %.3F rg %s %s Td (%s) Tj ET\n",
            $font,
            self::num($size),
            $rgb[0],
            $rgb[1],
            $rgb[2],
            self::num($x),
            self::num($y),
            $encoded
        );
    }

    private static function rectFill(float $x, float $y, float $w, float $h, array $rgb): string
    {
        return sprintf(
            "%.3F %.3F %.3F rg %s %s %s %s re f\n",
            $rgb[0],
            $rgb[1],
            $rgb[2],
            self::num($x),
            self::num($y),
            self::num($w),
            self::num($h)
        );
    }

    private static function rectStroke(float $x, float $y, float $w, float $h, array $rgb, float $width): string
    {
        return sprintf(
            "%.3F %.3F %.3F RG %s w %s %s %s %s re S\n",
            $rgb[0],
            $rgb[1],
            $rgb[2],
            self::num($width),
            self::num($x),
            self::num($y),
            self::num($w),
            self::num($h)
        );
    }

    private static function line(float $x1, float $y1, float $x2, float $y2, array $rgb, float $width): string
    {
        return sprintf(
            "%.3F %.3F %.3F RG %s w %s %s m %s %s l S\n",
            $rgb[0],
            $rgb[1],
            $rgb[2],
            self::num($width),
            self::num($x1),
            self::num($y1),
            self::num($x2),
            self::num($y2)
        );
    }

    private static function encodeWinAnsi(string $utf8): string
    {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $utf8);
        if ($converted === false) {
            $converted = preg_replace('/[^\x20-\x7E]/', '?', $utf8) ?? '';
        }
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $converted);
    }

    /** @return string[] */
    private static function wrapText(string $text, int $maxChars): array
    {
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');
        if ($text === '') {
            return [''];
        }
        $lines = [];
        while (mb_strlen($text, 'UTF-8') > $maxChars) {
            $slice = mb_substr($text, 0, $maxChars, 'UTF-8');
            $spacePos = mb_strrpos($slice, ' ', 0, 'UTF-8');
            if ($spacePos !== false && $spacePos > (int) ($maxChars / 2)) {
                $slice = mb_substr($text, 0, $spacePos, 'UTF-8');
                $text = ltrim(mb_substr($text, $spacePos + 1, null, 'UTF-8'));
            } else {
                $text = mb_substr($text, $maxChars, null, 'UTF-8');
            }
            $lines[] = $slice;
        }
        if ($text !== '') {
            $lines[] = $text;
        }
        return $lines;
    }

    private static function num(float $v): string
    {
        return number_format($v, 2, '.', '');
    }
}
