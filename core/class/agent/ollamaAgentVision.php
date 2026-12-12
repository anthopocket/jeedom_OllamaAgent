<?php
/* Vision : chargement et réduction des images, verdict de levée de doute */

trait ollamaAgentVision {

    /** Image depuis un fichier, une URL (http) ou une commande Jeedom (#id# ou #[Objet][Eq][Cmd]#) dont la valeur est un chemin ou une URL */
    public function loadImage($source, $depth = 0) {
        $source = trim((string)$source);
        if ($source === '' || $depth > 2) {
            return null;
        }
        if (preg_match('/^#.+#$/', $source)) {
            $cmd = self::cmdFromConfig($source);
            if (is_object($cmd) && $cmd->getType() == 'info') {
                return $this->loadImage((string)$cmd->execCmd(), $depth + 1);
            }
            log::add('ollamaAgent', 'warning', '[Image] Commande introuvable : ' . $source);
            return null;
        }
        if (preg_match('#^https?://#i', $source)) {
            $ch = curl_init($source);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 4);
            $data = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($data === false || $data === '' || $code < 200 || $code >= 300) {
                log::add('ollamaAgent', 'warning', '[Image] Téléchargement impossible (HTTP ' . $code . ') : ' . $source);
                return null;
            }
        } else {
            if (!is_file($source)) {
                log::add('ollamaAgent', 'warning', '[Image] Fichier introuvable : ' . $source);
                return null;
            }
            $data = @file_get_contents($source);
            if ($data === false) {
                return null;
            }
        }
        $max = (int)$this->getConfiguration('image_max_width', $this->agentType() == 'vision' ? 640 : 0);
        if ($max > 0 && preg_match('/_x(\d)_\d{8}_/', basename((string)$source), $m)) {
            $max *= (int)$m[1]; // plusieurs photos côte à côte : chacune garde sa largeur
        }
        return self::resizeImage($data, $max);
    }

    /** Réduit l'image à une largeur maximale (plus rapide à analyser). 0 = taille d'origine */
    public static function resizeImage($data, $maxWidth) {
        if ($maxWidth <= 0 || !function_exists('imagecreatefromstring')) {
            return $data;
        }
        $img = @imagecreatefromstring($data);
        if ($img === false) {
            return $data;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        if ($w <= $maxWidth) {
            imagedestroy($img);
            return $data;
        }
        $nh = (int)round($h * $maxWidth / $w);
        $small = imagecreatetruecolor($maxWidth, $nh);
        imagecopyresampled($small, $img, 0, 0, 0, 0, $maxWidth, $nh, $w, $h);
        ob_start();
        imagejpeg($small, null, 85);
        $out = ob_get_clean();
        imagedestroy($img);
        imagedestroy($small);
        return $out !== '' ? $out : $data;
    }

    /** Verdict de la vision : INTRUSION / RAS / DOUTE (réponse hors format = DOUTE, erreur = ERREUR) */
    public static function parseVerdict($reply, $isError = false) {
        if ($isError) {
            return ['verdict' => 'ERREUR', 'description' => (string)$reply];
        }
        $txt = trim((string)$reply);
        if (preg_match('/\b(INTRUSION|RAS|DOUTE)\b\s*[:\-–—]?\s*(.*)$/su', $txt, $m)) {
            return ['verdict' => $m[1], 'description' => trim(preg_replace('/\s+/', ' ', $m[2]))];
        }
        return ['verdict' => 'DOUTE', 'description' => self::shortValue($txt, 200)];
    }
}
