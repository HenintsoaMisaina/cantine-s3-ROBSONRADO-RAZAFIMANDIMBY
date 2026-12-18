<?php

use App\Database;

function getReservation($id)
{
    $pdo = Database::connexion();

    $stmt = $pdo->prepare('SELECT * FROM reservations WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $reservation = $stmt->fetch();
    return $reservation;
}

function annulerReservation($id, $date_jour, $remboursement)
{
    $pdo = Database::connexion();

    $stmt = $pdo->prepare("UPDATE reservations SET statut = 'annulee', date_annulation = :date_annulation, remboursement = :remboursement WHERE id = :id");
    $stmt->execute([
        ':date_annulation' => $date_jour,
        ':remboursement' => $remboursement,
        ':id' => $id,
    ]);
}

function ecart_jours($de, $a)
{
    return (int) (new DateTime($de))->diff(new DateTime($a))->format('%r%a');
}

function pourcentage_remboursement($ecart)
{
    if ($ecart >= 7) {
        return 100;
    }
    if ($ecart >= 3) {
        return 50;
    }
    return 0;
}

function r8($id, $date_jour)
{
    $reservation = getReservation($id);

    if ($reservation === false) {
        throw new Exception("R8 : la réservation n° $id n'existe pas.");
    }

    if ($reservation['statut'] === 'annulee') {
        throw new Exception("R8 : la réservation n° $id est déjà annulée.");
    }

    $ecart = ecart_jours($date_jour, $reservation['date_debut']);

    if ($ecart < 0) {
        throw new Exception("R8 : la réservation n° $id a déjà commencé, annulation refusée.");
    }

    $montant = (int) $reservation['montant'];
    $pourcentage = pourcentage_remboursement($ecart);

    $remboursement = intdiv($montant * $pourcentage, 100);

    annulerReservation($id, $date_jour, $remboursement);

    return $remboursement;
}

Flight::route('POST /annuler/@id', function ($id) {
    $donnees = Flight::request()->data->getData();
    $date_jour = $donnees['date_jour'] ?? '';

    try {
        $remboursement = r8($id, $date_jour);
        afficherAccueil("Réservation n° $id annulée. Remboursement : " . $remboursement . ' Ar', 'succes', [], $date_jour);
    } catch (Exception $e) {
        afficherAccueil($e->getMessage(), 'erreur', [], $date_jour);
    }
});
