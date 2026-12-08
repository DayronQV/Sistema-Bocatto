<?php

namespace App\Models\Concerns;

/** Arma patrones LIKE seguros: el texto del usuario nunca actúa como comodín (% o _). */
trait EscapesLike
{
    /** Devuelve «%texto%» con los comodines del texto escapados. */
    public static function containsPattern(string $text): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $text).'%';
    }
}
