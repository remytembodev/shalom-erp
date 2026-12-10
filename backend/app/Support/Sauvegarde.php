<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

/**
 * Sauvegardes sans outil externe (adapté à l'hébergement mutualisé) : export SQL de la base écrit en PHP,
 * avec ou sans les pièces jointes, dans une archive zip rangée dans storage/app/private/sauvegardes.
 *
 * - « base » : la base seule, chaque jour (14 conservées) ;
 * - « complete » : la base, les pièces jointes et la clé de chiffrement, chaque semaine (4 conservées).
 * Restauration : voir LISEZMOI.txt dans chaque archive et DEPLOIEMENT.md.
 */
class Sauvegarde
{
    public const GARDER = ['base' => 14, 'complete' => 4];

    /** Tables volatiles : leur structure est sauvegardée, pas leur contenu. */
    private const SANS_DONNEES = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'personal_access_tokens'];

    /** Dossier privé des archives de sauvegarde (jamais accessible depuis le web). */
    public static function dossier(): string
    {
        return storage_path('app/private/sauvegardes');
    }

    /** Crée une archive et renvoie son nom de fichier ; supprime ensuite les archives les plus anciennes. */
    public static function creer(bool $complete = false): string
    {
        @set_time_limit(0);
        File::ensureDirectoryExists(self::dossier(), 0700);
        $type = $complete ? 'complete' : 'base';
        $nom = 'sauvegarde-'.now()->format('Ymd-His').'-'.$type.'.zip';
        for ($n = 2; is_file(self::dossier().'/'.$nom); $n++) { // deux sauvegardes dans la même seconde
            $nom = 'sauvegarde-'.now()->format('Ymd-His')."-$n-$type.zip";
        }
        $temp = tempnam(sys_get_temp_dir(), 'erp');

        try {
            $zip = new ZipArchive;
            if ($zip->open(self::dossier().'/'.$nom, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                throw new RuntimeException("Impossible de créer l'archive de sauvegarde.");
            }
            DB::getDriverName() === 'sqlite' ? self::exporterSqlite($temp) : self::exporterMysql($temp);
            $zip->addFile($temp, 'base.sql');
            if ($complete) {
                self::ajouterFichiers($zip);
            }
            $zip->addFromString('LISEZMOI.txt', self::lisezmoi($type));
            $zip->close();
        } finally {
            @unlink($temp);
        }
        @chmod(self::dossier().'/'.$nom, 0600);
        self::nettoyer($type);
        Erp::journal('Sauvegarde', null, null, $nom);

        return $nom;
    }

    /** Archives présentes, de la plus récente à la plus ancienne. */
    public static function liste(): Collection
    {
        return collect(glob(self::dossier().'/sauvegarde-*.zip') ?: [])
            ->map(fn ($f) => ['nom' => basename($f), 'taille' => filesize($f), 'date' => filemtime($f),
                'type' => str_ends_with($f, '-complete.zip') ? 'complete' : 'base'])
            ->sortByDesc('date')->values();
    }

    /** Chemin d'une archive à partir de son nom, après contrôle strict du nom (pas de ../). */
    public static function chemin(string $nom): ?string
    {
        if (! preg_match('/^sauvegarde-\d{8}-\d{6}-(\d+-)?(base|complete)\.zip$/', $nom)) {
            return null;
        }
        $f = self::dossier().'/'.$nom;

        return is_file($f) ? $f : null;
    }

    /** Vrai si la dernière sauvegarde de ce type date de plus de $jours jours (ou n'existe pas). */
    public static function aFaire(string $type, int $jours): bool
    {
        $derniere = self::liste()->firstWhere('type', $type);

        return ! $derniere || $derniere['date'] < now()->subDays($jours)->addHour()->timestamp;
    }

    /** Export SQL complet (structure + données) d'une base MySQL / MariaDB, en flux pour économiser la mémoire. */
    private static function exporterMysql(string $chemin): void
    {
        $pdo = DB::getPdo();
        $f = fopen($chemin, 'w');
        fwrite($f, '-- Sauvegarde Ekenge Pilote du '.now()->format('d/m/Y H:i')."\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
        $tables = collect(DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"))->map(fn ($t) => array_values((array) $t)[0]);
        foreach ($tables as $table) {
            $q = '`'.str_replace('`', '``', $table).'`';
            $creation = array_values((array) DB::selectOne("SHOW CREATE TABLE $q"))[1];
            fwrite($f, "DROP TABLE IF EXISTS $q;\n$creation;\n");
            if (in_array($table, self::SANS_DONNEES, true)) {
                fwrite($f, "\n");

                continue;
            }
            $colonnes = null;
            $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
            $requete = $pdo->query("SELECT * FROM $q", \PDO::FETCH_ASSOC);
            $lot = [];
            foreach ($requete as $ligne) {
                $colonnes ??= '('.implode(', ', array_map(fn ($c) => '`'.str_replace('`', '``', $c).'`', array_keys($ligne))).')';
                $lot[] = '('.implode(', ', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $ligne)).')';
                if (count($lot) === 200) {
                    fwrite($f, "INSERT INTO $q $colonnes VALUES\n".implode(",\n", $lot).";\n");
                    $lot = [];
                }
            }
            if ($lot) {
                fwrite($f, "INSERT INTO $q $colonnes VALUES\n".implode(",\n", $lot).";\n");
            }
            $requete->closeCursor();
            $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
            fwrite($f, "\n");
        }
        fwrite($f, "SET FOREIGN_KEY_CHECKS=1;\n");
        fclose($f);
    }

    /** Export SQL d'une base SQLite (poste de développement) ; restauration : sqlite3 database.sqlite < base.sql */
    private static function exporterSqlite(string $chemin): void
    {
        $pdo = DB::getPdo();
        $f = fopen($chemin, 'w');
        fwrite($f, '-- Sauvegarde Ekenge Pilote du '.now()->format('d/m/Y H:i')."\nPRAGMA foreign_keys=OFF;\nBEGIN;\n\n");
        $objets = DB::select("SELECT type, name, sql FROM sqlite_master WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ORDER BY type = 'index'");
        foreach ($objets as $o) {
            $q = '"'.str_replace('"', '""', $o->name).'"';
            if ($o->type === 'index') {
                fwrite($f, $o->sql.";\n");

                continue;
            }
            fwrite($f, "DROP TABLE IF EXISTS $q;\n{$o->sql};\n");
            if (in_array($o->name, self::SANS_DONNEES, true)) {
                continue;
            }
            foreach ($pdo->query("SELECT * FROM $q", \PDO::FETCH_ASSOC) as $ligne) {
                fwrite($f, "INSERT INTO $q VALUES(".implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $ligne)).");\n");
            }
        }
        fwrite($f, "COMMIT;\n");
        fclose($f);
    }

    /** Pièces jointes (disque privé, hors sauvegardes) et clé de chiffrement générée sur le serveur. */
    private static function ajouterFichiers(ZipArchive $zip): void
    {
        $racine = storage_path('app/private');
        foreach (File::allFiles($racine) as $fichier) {
            $relatif = str_replace('\\', '/', $fichier->getRelativePathname());
            if (! str_starts_with($relatif, 'sauvegardes/')) {
                $zip->addFile($fichier->getPathname(), 'fichiers/'.$relatif);
            }
        }
        if (is_file(storage_path('app/.cle'))) {
            $zip->addFile(storage_path('app/.cle'), 'cle/.cle');
        }
    }

    private static function nettoyer(string $type): void
    {
        self::liste()->where('type', $type)->slice(self::GARDER[$type])->each(fn ($a) => @unlink(self::dossier().'/'.$a['nom']));
    }

    private static function lisezmoi(string $type): string
    {
        $base = DB::getDriverName() === 'sqlite' ? 'base.sql : export de la base SQLite (sqlite3 database.sqlite < base.sql).'
            : 'base.sql : à importer dans une base MySQL vide (phpMyAdmin du LWS Panel, onglet « Importer »).';

        return 'Sauvegarde Ekenge Pilote du '.now()->format('d/m/Y H:i').' ('.($type === 'complete' ? 'complète' : 'base seule').")\n\n- $base\n"
            .($type === 'complete' ? "- fichiers/ : à recopier dans erp/storage/app/private/ (pièces jointes).\n- cle/.cle : à recopier dans erp/storage/app/.cle (sans elle, la double authentification devra être refaite).\n" : '')
            ."\nConservez cette archive en lieu sûr : elle contient toutes les données de l'entreprise.\n";
    }
}
