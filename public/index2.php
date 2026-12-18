<?php

use App\Database;



function check_date_ecart($date_jour, $date_debut)
{
    $a = new DateTime($date_jour);
    $b = new DateTime($date_debut);
    $ecart = (int) $a->diff($b)->format('%r%a');

    if ($ecart < 2) {
        return false;
    }
    return true;
}

function check_couverts_daily($couverts, $date_debut, $date_fin)
{

    $capacite_max = 120;
    $couverts = (int) $couverts;

    $pdo = Database::connexion();
    $stmt = $pdo->prepare("
        SELECT
            id,
            couverts,
            date_debut AS date_debut_base,
            date_fin AS date_fin_base
        FROM reservations
        WHERE statut = 'confirmee'
          AND date_debut <= ?
          AND date_fin >= ?
    ");

    $stmt->execute([$date_fin, $date_debut]);

    $reservations = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $par_jour = [];

    foreach ($reservations as $res) {
        $d = new DateTime(max($date_debut, $res['date_debut_base']));
        $f = new DateTime(min($date_fin, $res['date_fin_base']));


        while ($d <= $f) {
            $jour = $d->format('Y-m-d');
            $par_jour[$jour] = ($par_jour[$jour] ?? 0) + (int) $res['couverts'];

            if ($par_jour[$jour] + $couverts > $capacite_max) {
                return false;
            }

            $d->modify('+1 day');
        }
    }

    return true;
}