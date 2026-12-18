<?php 
namespace Bungalows;
use PDO;
final class Disponibilite{
    public function __construct(private PDO $db) {}
     
    public function __EstLibre(int $idBungalow, string $arrivee, string $depart, ?int $idAIgnorer = null): bool{
        $sql = "SELECT COUNT(*) FROM reservation
                WHERE id_bungalow = :b AND statut = 'CONFIRMEE'
                  AND arrivee < :depart AND depart > :arrivee
                  AND (:ignore IS NULL OR id <> :ignore)";
        $st = $this->db->prepare($sql);
        $st->execute([':b' => $idBungalow, ':arrivee' => $arrivee, ':depart' => $depart, ':ignore' => $idAIgnorer]);
        if ((int) $st->fetchColumn() > 0) {
            return false;
        }

        $st = $this->db->prepare("SELECT COUNT(*) FROM fermeture
                WHERE id_bungalow = :b AND debut < :depart AND fin > :arrivee");
        $st->execute([':b' => $idBungalow, ':arrivee' => $arrivee, ':depart' => $depart]);
        return (int) $st->fetchColumn() === 0;
    }
    
}