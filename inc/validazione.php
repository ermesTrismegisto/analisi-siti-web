<?php
declare(strict_types=1);

function valida_url(string $url): bool
{
    $url = trim($url);
    if ($url === '') {
        return false;
    }

    $parti = parse_url($url);
    if ($parti === false || !isset($parti['scheme'], $parti['host'])) {
        return false;
    }

    $schema = strtolower($parti['scheme']);
    return in_array($schema, ['http', 'https'], true) && $parti['host'] !== '';
}

function valida_pseudonimo(string $pseudonimo): bool
{
    $pseudonimo = trim($pseudonimo);
    if ($pseudonimo === '' || mb_strlen($pseudonimo) > 50) {
        return false;
    }

    // Solo testo semplice: niente email o altri dati personali.
    return preg_match('/^[\p{L}\p{N} ._-]+$/u', $pseudonimo) === 1;
}

function e_url_locale(string $url): bool
{
    if (!valida_url($url)) {
        return false;
    }

    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    return in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);
}

function url_per_iframe(string $url): string
{
    if (!e_url_locale($url)) {
        return '';
    }

    return htmlspecialchars(trim($url), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
