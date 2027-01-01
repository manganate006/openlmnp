<?php

namespace App\Services\Csv;

use App\Models\User;
use App\Services\Vault\DocumentCipher;
use App\Support\DocumentStorage;
use App\Support\Vault;
use Illuminate\Support\Facades\Storage;

/**
 * Les fichiers d'un dossier exporté : justificatifs et photos des biens.
 *
 * L'archive JSON les désigne par un nom unique et une empreinte, jamais par leur chemin :
 * celui-ci contient l'identifiant du compte, qui change d'une installation à l'autre.
 */
class DossierFiles
{
    /** @var array<string, string> nom dans l'archive => chemin absolu à la source */
    private array $files = [];

    /** @var array<string, true> noms déjà pris, en minuscules (disques insensibles à la casse) */
    private array $taken = [];

    /** @var list<string> */
    private array $missing = [];

    /** @var list<string> */
    private array $encrypted = [];

    public function __construct(private readonly DocumentCipher $cipher)
    {
    }

    /**
     * Décrit un fichier pour l'archive. `sha256` est vide quand le fichier ne peut pas partir
     * (introuvable, hors du dossier du compte, chiffré) : l'import sait alors qu'il manque.
     *
     * @return array{file: string, sha256: ?string}|null
     */
    public function describe(?string $path, User $user): ?array
    {
        if (blank($path)) {
            return null;
        }

        $name = $this->uniqueName(basename($path));

        // Un chemin enregistré avant GHSA-j4gm-g8m8-93x2 peut viser le dossier d'un autre compte.
        if (! DocumentStorage::isOwnedBy($path, $user->id)) {
            $this->missing[] = $path;

            return ['file' => $name, 'sha256' => null];
        }

        // `readDisk()` porte le repli sur la racine d'avant Laravel 11.
        $disk = DocumentStorage::readDisk($path);

        if (! $disk->exists($path)) {
            $this->missing[] = $path;

            return ['file' => $name, 'sha256' => null];
        }

        $absolute = $disk->path($path);

        if ($this->cipher->isEncryptedFile($absolute)) {
            $this->encrypted[] = $path;

            return ['file' => $name, 'sha256' => null];
        }

        $this->files[$name] = $absolute;

        return ['file' => $name, 'sha256' => hash_file('sha256', $absolute)];
    }

    /** @return array<string, string> */
    public function files(): array
    {
        return $this->files;
    }

    /** @return list<string> */
    public function missing(): array
    {
        return $this->missing;
    }

    /** @return list<string> */
    public function encrypted(): array
    {
        return $this->encrypted;
    }

    /** Deux factures du même nom, rangées dans deux dossiers, s'écrasaient à la copie. */
    private function uniqueName(string $name): string
    {
        $base = pathinfo($name, PATHINFO_FILENAME);
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $candidate = $name;

        for ($i = 2; isset($this->taken[mb_strtolower($candidate)]); $i++) {
            $candidate = $base . '-' . $i . ($extension === '' ? '' : '.' . $extension);
        }

        $this->taken[mb_strtolower($candidate)] = true;

        return $candidate;
    }

    /**
     * Chemin d'un fichier de l'archive, contrôlé : le nom vient d'un JSON reçu de l'extérieur.
     *
     * @param  array{file?: mixed, sha256?: mixed}  $entry
     *
     * @throws \RuntimeException
     */
    public static function locate(string $directory, array $entry): string
    {
        $name = $entry['file'] ?? null;

        if (! is_string($name) || $name === '' || $name === '.' || $name === '..'
            || preg_match('#[/\\\\\x00-\x1f]#', $name) === 1) {
            throw new \RuntimeException('Archive invalide : nom de fichier refusé.');
        }

        $path = rtrim($directory, '/') . '/' . $name;

        if (is_link($path) || ! is_file($path)) {
            throw new \RuntimeException("Justificatif absent du dossier fourni : {$name}");
        }

        if (! hash_equals((string) ($entry['sha256'] ?? ''), (string) hash_file('sha256', $path))) {
            throw new \RuntimeException("Justificatif modifié ou abîmé depuis l'export : {$name}");
        }

        return $path;
    }

    /** Range un fichier dans le dossier du compte, chiffré si son coffre-fort est actif. */
    public static function store(string $source, string $name, string $folder, User $user): string
    {
        $disk = Storage::disk('local');
        $directory = 'documents/' . $user->id . '/' . $folder . '/';
        $base = pathinfo($name, PATHINFO_FILENAME);
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $target = $directory . $name;

        for ($i = 2; $disk->exists($target); $i++) {
            $target = $directory . $base . '-' . $i . ($extension === '' ? '' : '.' . $extension);
        }

        $stream = fopen($source, 'rb');

        if ($stream === false) {
            throw new \RuntimeException("Justificatif illisible : {$name}");
        }

        try {
            DocumentStorage::putProtected($stream, $target, $user, filesize($source) ?: 0);
        } catch (\Throwable $exception) {
            $disk->delete($target);

            throw $exception;
        } finally {
            is_resource($stream) && fclose($stream);
        }

        if (! $disk->exists($target)) {
            throw new \RuntimeException("Écriture impossible du justificatif : {$name}");
        }

        return $target;
    }

    public static function assertWritable(User $user): void
    {
        if ($reason = Vault::blockedReasonFor($user)) {
            throw new \RuntimeException($reason);
        }
    }
}
