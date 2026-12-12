<?php

declare(strict_types=1);

$sources = json_decode(stream_get_contents(STDIN), false, 512, JSON_THROW_ON_ERROR);
$result = new stdClass();

foreach ($sources as $path => $source) {
    $offset = 0;
    $spans = [];

    foreach (token_get_all($source) as $token) {
        $text = is_array($token) ? $token[1] : $token;
        $end = $offset + strlen($text);
        $kind = match (is_array($token) ? $token[0] : null) {
            T_COMMENT, T_DOC_COMMENT => 'php',
            T_INLINE_HTML => 'html',
            default => null,
        };
        if ($kind !== null) {
            $spans[] = [$kind, $offset, $end];
        }
        $offset = $end;
    }

    $result->{$path} = $spans;
}

echo json_encode($result, JSON_THROW_ON_ERROR);
