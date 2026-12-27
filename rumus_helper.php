<?php
// Evaluator rumus kalori (dipakai kelola_rumus.php dan pantau_user.php)

/*
 * Evaluator rumus yang aman (tanpa eval).
 * Mendukung: angka, + - * / ( ), minus unary, dan variabel:
 *   berat (kg), tinggi (cm), usia (tahun), gender (Male = 1, Female = 0)
 */
const VARIABEL_RUMUS = ["berat", "tinggi", "usia", "gender"];

function hitungRumus(string $expr, array $vars): float {
    if (!preg_match_all('/\s*(\d+(?:\.\d+)?|[a-z_]+|[-+*\/()])/A', $expr, $m)
        || strlen(implode("", $m[0])) !== strlen($expr)) {
        throw new InvalidArgumentException("Ada karakter yang tidak diizinkan.");
    }
    $t = $m[1];
    $i = 0;

    $expr_ = function () use (&$expr_, &$term, &$t, &$i) {
        $v = $term();
        while (isset($t[$i]) && ($t[$i] === "+" || $t[$i] === "-")) {
            $op = $t[$i++];
            $r = $term();
            $v = $op === "+" ? $v + $r : $v - $r;
        }
        return $v;
    };
    $term = function () use (&$expr_, &$term, &$factor, &$t, &$i) {
        $v = $factor();
        while (isset($t[$i]) && ($t[$i] === "*" || $t[$i] === "/")) {
            $op = $t[$i++];
            $r = $factor();
            if ($op === "/" && $r == 0) {
                throw new InvalidArgumentException("Pembagian dengan nol.");
            }
            $v = $op === "*" ? $v * $r : $v / $r;
        }
        return $v;
    };
    $factor = function () use (&$expr_, &$factor, &$t, &$i, $vars) {
        if (!isset($t[$i])) {
            throw new InvalidArgumentException("Rumus belum lengkap.");
        }
        $tok = $t[$i++];
        if ($tok === "-") return -$factor();
        if ($tok === "(") {
            $v = $expr_();
            if (!isset($t[$i]) || $t[$i++] !== ")") {
                throw new InvalidArgumentException("Tanda kurung tidak seimbang.");
            }
            return $v;
        }
        if (is_numeric($tok)) return (float)$tok;
        if (in_array($tok, VARIABEL_RUMUS, true)) return (float)$vars[$tok];
        throw new InvalidArgumentException("Variabel \"$tok\" tidak dikenal.");
    };

    $hasil = $expr_();
    if ($i !== count($t)) {
        throw new InvalidArgumentException("Susunan rumus tidak valid.");
    }
    return $hasil;
}
