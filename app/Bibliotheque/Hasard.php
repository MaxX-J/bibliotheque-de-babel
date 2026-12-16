<?php

namespace App\Bibliotheque;

/**
 * F7 auHasard() : tire une adresse de page au hasard, sans graine.
 *
 * Chaque page de la bibliothèque a la même chance de sortir. Un entier aléatoire ordinaire
 * (64 bits) ne tomberait que dans les tout premiers hexagones : on tire donc directement un
 * numéro de page entre 0 et N − 1, où N = 29^3200 a 15 546 bits.
 *
 * Méthode du rejet : on tire autant de bits que N en a, avec le générateur cryptographique
 * de PHP (random_bytes), et on recommence si le nombre dépasse N − 1. Comme N > 2^15545,
 * un tirage sur deux au moins est accepté, et le résultat est exactement uniforme.
 */
final class Hasard
{
    public static function auHasard(): Adresse
    {
        // N, le nombre total de pages : un nombre géant, manipulé avec GMP (grands entiers).
        $n = Adresse::nombreDePages();
        // Le nombre de bits de N (la longueur de N écrit en binaire).
        $bits = strlen(gmp_strval($n, 2));
        $octets = max(1, intdiv($bits + 7, 8));
        $bitsEnTrop = $octets * 8 - $bits;

        do {
            // random_bytes : générateur cryptographique, imprévisible. gmp_import transforme ces
            // octets en un grand entier.
            $numero = gmp_import(random_bytes($octets));
            // On a tiré des octets entiers : on retire les bits en trop (division par 2^k).
            $numero = gmp_div_q($numero, gmp_pow(2, $bitsEnTrop));
        } while (gmp_cmp($numero, $n) >= 0);
        // Trop grand (≥ N) : on rejette et on recommence. Couper avec un modulo favoriserait
        // les petits numéros ; le rejet garde toutes les pages exactement équiprobables.

        // Le numéro de page (0 à N − 1) est converti en adresse hexagone-mur-étagère-volume:page.
        return Adresse::depuisNumero($numero);
    }
}
