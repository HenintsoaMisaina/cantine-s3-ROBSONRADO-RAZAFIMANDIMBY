<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Database;

Flight::set('flight.views.path', __DIR__ . '/../views');

// Page d'accueil : formulaire de réservation et liste des réservations.
function afficherAccueil($message, $type, $saisie, $dateJour)
{
    $pdo = Database::connexion();

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => $message,
        'type' => $type,
        'saisie' => $saisie,
        'dateJour' => $dateJour,
    ]);
}

Flight::route('GET /', function () {
    afficherAccueil(null, 'succes', [], '2026-03-02');
});

// Vos routes sont à ajouter ici, avant Flight::start() (voir ENONCE.md).

function reserver($client, $menu, $couverts, $date_debut, $date_fin, $date_jour)
{
    $pdo = Database::connexion();

    $stmt = $pdo->prepare('INSERT INTO reservations (client, menu, couverts, date_debut, date_fin , montant, date_reservation) VALUES (:client, :menu, :couverts, :date_debut, :date_fin, :montant, :date_reservation )');
    $stmt->execute([
        ':client' => $client,
        ':menu' => $menu,
        ':couverts' => $couverts,
        ':date_debut' => $date_debut,
        ':date_fin' => $date_fin,
        ':montant' => 0,
        ':date_reservation' => $date_jour,
    ]);
}

function check_nom($texte)
{
    $nom = trim($texte);

    $longeur = strlen($nom);

    return $longeur >= 1 && $longeur <= 40;
}

function check_couverts($texte)
{
    $couverts = trim($texte);

    return is_numeric($couverts) && $couverts >= 1 && $couverts <= 50;
}

function check_menu($texte)
{
    $pdo = Database::connexion();
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM menus WHERE code = :code');
    $stmt->execute([':code' => $texte]);

    return (int) $stmt->fetchColumn() > 0;
}

function r1($client, $couverts, $menu)
{
    return check_nom($client) && check_couverts($couverts) && check_menu($menu);
}

function check_date($texte)
{
    $d = DateTime::createFromFormat('!Y-m-d', $texte);
    $valide = $d !== false && $d->format('Y-m-d') === $texte;
    return $valide;
}

function r2($date_debut, $date_fin)
{
    if (!check_date($date_debut) || !check_date($date_fin)) {
        return false;
    }

    if ($date_fin < $date_debut) {
        return false;
    }

    $ecart = (int) (new DateTime($date_debut))->diff(new DateTime($date_fin))->format('%a');

    return $ecart + 1 <= 5;
}



Flight::route('POST /reserver', function () {
    $donnees = Flight::request()->data->getData();
    $client = $donnees['client'] ?? '';
    $menu = $donnees['menu'] ?? '';
    $couverts = $donnees['couverts'] ?? '';
    $date_debut = $donnees['date_debut'] ?? '';
    $date_fin = $donnees['date_fin'] ?? '';
    $date_jour = $donnees['date_jour'] ?? '';

    try {
        if (!r1($client, $couverts, $menu)) {
            afficherAccueil('Erreur lors de la réservation : R1', 'erreur', $donnees, $date_jour);
            return;
        }

        if (!r2($date_debut, $date_fin)) {
            afficherAccueil('Erreur lors de la réservation : R2', 'erreur', $donnees, $date_jour);
            return;
        }

        reserver($client, $menu, $couverts, $date_debut, $date_fin, $date_jour);
        afficherAccueil("Réservation enregistrée.", 'succes', [], $date_jour);
    } catch (Exception $e) {
        afficherAccueil('Erreur lors de la réservation : ' . $e->getMessage(), 'erreur', $donnees, $date_jour);
    }
});

Flight::start();
