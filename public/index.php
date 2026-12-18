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

Flight::route('POST /reserver', function () {
    $donnees = Flight::request()->data->getData();
    $client = $donnees['client'] ?? '';
    $menu = $donnees['menu'] ?? '';
    $couverts = $donnees['couverts'] ?? '';
    $date_debut = $donnees['date_debut'] ?? '';
    $date_fin = $donnees['date_fin'] ?? '';
    $date_jour = $donnees['date_jour'] ?? '';

    try {
        $id = reserver($client, $menu, $couverts, $date_debut, $date_fin, $date_jour);
        afficherAccueil("Réservation enregistrée.", 'succes', [], $date_jour);
    } catch (Exception $e) {
        afficherAccueil('Erreur lors de la réservation : ' . $e->getMessage(), 'erreur', $donnees, $date_jour);
    }
});

Flight::start();
