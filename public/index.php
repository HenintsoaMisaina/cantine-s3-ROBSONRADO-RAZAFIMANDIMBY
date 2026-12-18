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

function reserver($client, $menu, $couverts, $date_debut, $date_fin, $date_jour, $montant)
{
    $pdo = Database::connexion();

    $stmt = $pdo->prepare('INSERT INTO reservations (client, menu, couverts, date_debut, date_fin , montant, date_reservation) VALUES (:client, :menu, :couverts, :date_debut, :date_fin, :montant, :date_reservation )');
    $stmt->execute([
        ':client' => $client,
        ':menu' => $menu,
        ':couverts' => $couverts,
        ':date_debut' => $date_debut,
        ':date_fin' => $date_fin,
        ':montant' => $montant,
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

function r3($date_jour, $date_debut)
{
    $a = new DateTime($date_jour);
    $b = new DateTime($date_debut);
    $ecart = (int) $a->diff($b)->format('%r%a');

    if ($ecart < 2) {
        return false;
    }
    return true;
}

function r4($couverts, $date_debut, $date_fin)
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


function get_prix_menu(string $menu): int
{
    $pdo = Database::connexion();
    $stmt = $pdo->prepare('SELECT prix FROM menus WHERE code = :code');
    $stmt->execute([':code' => $menu]);
    $prix = $stmt->fetchColumn();

    if ($prix === false) {
        throw new RuntimeException('Menu introuvable.');
    }

    return (int) $prix;
}
function r5(string $menu, $couverts, string $date_jour, string $date_debut, string $date_fin): array
{
    $a = new DateTime($date_jour);
    $b = new DateTime($date_debut);
    $ecart = (int) $a->diff($b)->format('%r%a');

    $dd = new DateTime($date_debut);
    $df = new DateTime($date_fin);
    $duree = (int) $dd->diff($df)->format('%r%a') + 1;

    $repas = (int) $couverts * $duree;
    $prix = get_prix_menu($menu);
    $montant = $repas * $prix;

    if ($ecart >= 2 && $ecart <= 4) {
        $montant = $montant * 1.1;
    }

    return [
        'repas' => $repas,
        'montant' => $montant,
    ];
}

function r6(float $montant, int $repas): float
{
    if ($repas >= 100) {
        $montant *= 0.9;
    }

    return $montant;
}

function r7(float $montant): int
{
    return (int) (ceil($montant / 100) * 100);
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
        if (!r3($date_jour, $date_debut)) {
            afficherAccueil('Erreur lors de la réservation : R3', 'erreur', $donnees, $date_jour);
            return;
        }
        if (!r4($couverts, $date_debut, $date_fin)) {
            afficherAccueil('Erreur lors de la réservation : R4', 'erreur', $donnees, $date_jour);
            return;
        }
        $calcul = r5($menu, $couverts, $date_jour, $date_debut, $date_fin);
        $montant = r7(r6((float) $calcul['montant'], (int) $calcul['repas']));
        reserver($client, $menu, $couverts, $date_debut, $date_fin, $date_jour, $montant);
        afficherAccueil(
            'Réservation enregistrée — montant : ' . number_format($montant, 0, ',', ' ') . ' Ar.',
            'succes',
            [],
            $date_jour
        );
    } catch (Exception $e) {
        afficherAccueil('Erreur lors de la réservation : ' . $e->getMessage(), 'erreur', $donnees, $date_jour);
    }
});

Flight::start();
