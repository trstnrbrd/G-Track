<?php

/*
 * Only the messages GTrack words differently. Everything else falls through
 * to Laravel's own lang/en/validation.php (the two files are merged).
 */
return [
    // Every peso amount is validated 'decimal:0,2': whole pesos or centavos,
    // never "1e3" or "100.555" (which used to be rounded silently).
    'decimal' => 'Use at most 2 decimal places (centavos).',
];
