<?php

/**
 * @package     Kicktemp.Plugin
 * @subpackage  System.KickTours
 *
 * @copyright   (C) 2026 Kicktemp GmbH <https://www.kicktemp.com>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

/**
 * Installiert alle Touren aus tours/*.json in die Geführten Touren von Joomla,
 * aktualisiert sie bei jedem Update und entfernt sie bei der Deinstallation.
 *
 * Das JSON-Format entspricht dem JSON-Export des Guided Tours Toolkit
 * (https://github.com/joomla-extensions/tours-toolkit): {"tours": [ {…, "steps": [ … ]} ]}.
 */
return new class () implements ServiceProviderInterface {
    public function register(Container $container)
    {
        $container->set(
            InstallerScriptInterface::class,
            new class ($container->get(DatabaseInterface::class)) implements InstallerScriptInterface {
                /**
                 * Alle Touren dieses Plugins tragen dieses Präfix in ihrer Kennung (uid).
                 * Joomla lädt Sprachdateien solcher Touren automatisch aus dem Plugin-Ordner:
                 * language/xx-XX/plg_system_kicktours.<tourname>.ini und …_steps.ini
                 */
                private const PREFIX = 'plg_system_kicktours.';

                private const MINIMUM_JOOMLA = '5.4.0';

                private const MINIMUM_PHP = '8.1.0';

                private const POSITIONS = ['bottom', 'center', 'left', 'right', 'top'];

                private const STEP_TYPES = ['next' => 0, 'redirect' => 1, 'interactive' => 2];

                private const INTERACTIVE_TYPES = [
                    'submit'         => 1,
                    'text'           => 2,
                    'other'          => 3,
                    'button'         => 4,
                    'checkbox_radio' => 5,
                    'select'         => 6,
                ];

                /** @var string[] */
                private array $messages = [];

                public function __construct(private DatabaseInterface $db)
                {
                }

                public function preflight(string $type, InstallerAdapter $adapter): bool
                {
                    if ($type === 'uninstall') {
                        return true;
                    }

                    if (version_compare(PHP_VERSION, self::MINIMUM_PHP, '<')) {
                        Factory::getApplication()->enqueueMessage(
                            sprintf('Kick Tours benötigt PHP %s oder neuer.', self::MINIMUM_PHP),
                            'error'
                        );

                        return false;
                    }

                    if (version_compare(JVERSION, self::MINIMUM_JOOMLA, '<')) {
                        Factory::getApplication()->enqueueMessage(
                            sprintf('Kick Tours benötigt Joomla %s oder neuer.', self::MINIMUM_JOOMLA),
                            'error'
                        );

                        return false;
                    }

                    return true;
                }

                public function install(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                public function update(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                public function uninstall(InstallerAdapter $adapter): bool
                {
                    $removed = $this->removeTours([]);

                    if ($removed) {
                        Factory::getApplication()->enqueueMessage(
                            sprintf('Kick Tours: %d Tour(en) entfernt.', $removed)
                        );
                    }

                    return true;
                }

                public function postflight(string $type, InstallerAdapter $adapter): bool
                {
                    if (!\in_array($type, ['install', 'update', 'discover_install'], true)) {
                        return true;
                    }

                    $installer = $adapter->getParent();
                    $target    = ($installer->getPath('extension_root') ?: JPATH_PLUGINS . '/system/kicktours') . '/tours';

                    // Das Paket ist maßgeblich: Joomla lässt beim Update alte Dateien im Plugin-Ordner liegen.
                    $source = $installer->getPath('source') . '/tours';

                    if (!is_dir($source)) {
                        $source = $target;
                    }

                    try {
                        $installed = $this->syncTours($source);

                        if ($source !== $target) {
                            $this->removeStaleFiles($source, $target);
                        }
                    } catch (\Throwable $e) {
                        Factory::getApplication()->enqueueMessage('Kick Tours: ' . $e->getMessage(), 'error');

                        return false;
                    }

                    if ($type !== 'update') {
                        $this->enablePlugin();
                    }

                    $app = Factory::getApplication();

                    foreach ($this->messages as $message) {
                        $app->enqueueMessage('Kick Tours: ' . $message, 'warning');
                    }

                    if ($installed) {
                        $app->enqueueMessage(
                            sprintf(
                                'Kick Tours: %d Tour(en) installiert bzw. aktualisiert: %s',
                                \count($installed),
                                implode(', ', $installed)
                            )
                        );
                    }

                    return true;
                }

                /**
                 * Liest alle JSON-Dateien und spielt die Touren ein.
                 *
                 * @return string[]  Die Kennungen der eingespielten Touren
                 */
                private function syncTours(string $folder): array
                {
                    $files = glob($folder . '/*.json') ?: [];
                    sort($files);

                    $tours = [];

                    foreach ($files as $file) {
                        try {
                            $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
                        } catch (\JsonException $e) {
                            $this->messages[] = sprintf('%s ist kein gültiges JSON (%s) und wurde übersprungen.', basename($file), $e->getMessage());
                            continue;
                        }

                        foreach ($this->extractTours($data) as $index => $tour) {
                            $fallbackUid = pathinfo($file, PATHINFO_FILENAME) . ($index ? '-' . ($index + 1) : '');
                            $tour        = $this->normaliseTour($tour, $fallbackUid, basename($file));

                            if ($tour === null) {
                                continue;
                            }

                            if (isset($tours[$tour['uid']])) {
                                $this->messages[] = sprintf('Die Kennung %s ist doppelt vergeben, nur die erste Tour wurde eingespielt.', $tour['uid']);
                                continue;
                            }

                            $tours[$tour['uid']] = $tour;
                        }
                    }

                    foreach ($tours as $tour) {
                        $this->saveTour($tour);
                    }

                    // Touren, deren JSON-Datei entfernt wurde, verschwinden beim Update.
                    $this->removeTours(array_keys($tours));

                    return array_keys($tours);
                }

                /**
                 * Erlaubt drei Formen: {"tours": [...]}, eine einzelne Tour {..., "steps": [...]}, oder eine Liste von Touren.
                 */
                private function extractTours(mixed $data): array
                {
                    if (!\is_array($data)) {
                        return [];
                    }

                    if (isset($data['tours']) && \is_array($data['tours'])) {
                        return array_values(array_filter($data['tours'], 'is_array'));
                    }

                    if (isset($data['steps']) || isset($data['title'])) {
                        return [$data];
                    }

                    return array_is_list($data) ? array_values(array_filter($data, 'is_array')) : [];
                }

                private function normaliseTour(array $tour, string $fallbackUid, string $file): ?array
                {
                    $title = trim((string) ($tour['title'] ?? ''));

                    if ($title === '') {
                        $this->messages[] = sprintf('Eine Tour in %s hat keinen Titel und wurde übersprungen.', $file);

                        return null;
                    }

                    $uid = $this->normaliseUid((string) ($tour['uid'] ?? ''), $fallbackUid);

                    $extensions = $tour['extensions'] ?? ['*'];

                    if (\is_string($extensions)) {
                        $decoded    = json_decode($extensions, true);
                        $extensions = \is_array($decoded) ? $decoded : array_map('trim', explode(',', $extensions));
                    }

                    $extensions = array_values(array_filter(array_map('strval', (array) $extensions), 'strlen')) ?: ['*'];
                    $language   = (string) ($tour['language'] ?? '*') ?: '*';

                    $steps = [];

                    foreach (array_values((array) ($tour['steps'] ?? [])) as $position => $step) {
                        if (!\is_array($step)) {
                            continue;
                        }

                        $normalised = $this->normaliseStep($step, $language);

                        if ($normalised === null) {
                            $this->messages[] = sprintf('Schritt %d der Tour %s hat keinen Titel und wurde übersprungen.', $position + 1, $uid);
                            continue;
                        }

                        $steps[] = $normalised;
                    }

                    return [
                        'uid'         => $uid,
                        'title'       => $title,
                        'description' => (string) ($tour['description'] ?? ''),
                        'extensions'  => json_encode($extensions, JSON_UNESCAPED_SLASHES),
                        'url'         => ltrim((string) ($tour['url'] ?? ''), '/'),
                        'published'   => (int) ($tour['published'] ?? 1),
                        'language'    => $language,
                        'note'        => (string) ($tour['note'] ?? ''),
                        'access'      => $tour['access'] ?? 1,
                        'autostart'   => (int) (bool) ($tour['autostart'] ?? 0),
                        'steps'       => $steps,
                    ];
                }

                private function normaliseStep(array $step, string $language): ?array
                {
                    $title = trim((string) ($step['title'] ?? ''));

                    if ($title === '') {
                        return null;
                    }

                    $position = strtolower((string) ($step['position'] ?? 'center'));

                    $params = $step['params'] ?? null;

                    if (\is_string($params) && $params !== '') {
                        $params = json_decode($params, true);
                    }

                    return [
                        'title'            => $title,
                        'description'      => (string) ($step['description'] ?? ''),
                        'position'         => \in_array($position, self::POSITIONS, true) ? $position : 'center',
                        'target'           => trim((string) ($step['target'] ?? '')),
                        'type'             => $this->mapType($step['type'] ?? 0, self::STEP_TYPES, 0),
                        'interactive_type' => $this->mapType($step['interactive_type'] ?? 1, self::INTERACTIVE_TYPES, 1),
                        'url'              => ltrim((string) ($step['url'] ?? ''), '/'),
                        'published'        => (int) ($step['published'] ?? 1),
                        'language'         => (string) ($step['language'] ?? $language) ?: $language,
                        'note'             => (string) ($step['note'] ?? ''),
                        'params'           => \is_array($params) && $params ? json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                    ];
                }

                /**
                 * Akzeptiert Zahlen wie in der Datenbank (0, 1, 2 …) oder lesbare Namen ("interactive", "text" …).
                 */
                private function mapType(mixed $value, array $map, int $default): int
                {
                    if (is_numeric($value) && \in_array((int) $value, $map, true)) {
                        return (int) $value;
                    }

                    return $map[strtolower(trim((string) $value))] ?? $default;
                }

                /**
                 * Erzwingt das Präfix, damit Joomla die Sprachdateien im Plugin findet
                 * und die Tour bei der Deinstallation sicher zugeordnet werden kann.
                 */
                private function normaliseUid(string $uid, string $fallback): string
                {
                    $uid = strtolower(trim($uid));

                    if (str_starts_with($uid, self::PREFIX)) {
                        $uid = substr($uid, \strlen(self::PREFIX));
                    }

                    $name = trim((string) preg_replace('/[^a-z0-9_-]+/', '-', $uid), '-');

                    if ($name === '') {
                        $name = trim((string) preg_replace('/[^a-z0-9_-]+/', '-', strtolower($fallback)), '-') ?: 'tour';
                    }

                    return self::PREFIX . $name;
                }

                /**
                 * Legt eine Tour an oder aktualisiert sie. Bei bestehenden Touren bleiben
                 * Status und Zugriffsebene erhalten, denn die gehören der Website, nicht dem Plugin.
                 * Die Tour-ID bleibt stabil, damit der Autostart-Zustand der Benutzer erhalten bleibt.
                 */
                private function saveTour(array $tour): void
                {
                    $db     = $this->db;
                    $now    = Factory::getDate()->toSql();
                    $userId = (int) (Factory::getApplication()->getIdentity()?->id ?? 0);

                    $db->transactionStart();

                    try {
                        $query = $db->createQuery()
                            ->select($db->quoteName('id'))
                            ->from($db->quoteName('#__guidedtours'))
                            ->where($db->quoteName('uid') . ' = :uid')
                            ->bind(':uid', $tour['uid']);

                        $tourId = (int) $db->setQuery($query)->loadResult();

                        $row = (object) [
                            'title'       => $tour['title'],
                            'uid'         => $tour['uid'],
                            'description' => $tour['description'],
                            'extensions'  => $tour['extensions'],
                            'url'         => $tour['url'],
                            'language'    => $tour['language'],
                            'note'        => $tour['note'],
                            'autostart'   => $tour['autostart'],
                            'modified'    => $now,
                            'modified_by' => $userId,
                        ];

                        if ($tourId) {
                            $row->id = $tourId;
                            $db->updateObject('#__guidedtours', $row, 'id');
                        } else {
                            $query = $db->createQuery()
                                ->select('MAX(' . $db->quoteName('ordering') . ')')
                                ->from($db->quoteName('#__guidedtours'));

                            $row->ordering   = (int) $db->setQuery($query)->loadResult() + 1;
                            $row->published  = $tour['published'];
                            $row->access     = $this->resolveAccess($tour['access'], $tour['uid']);
                            $row->created    = $now;
                            $row->created_by = $userId;

                            $db->insertObject('#__guidedtours', $row, 'id');
                            $tourId = (int) $row->id;
                        }

                        $query = $db->createQuery()
                            ->delete($db->quoteName('#__guidedtour_steps'))
                            ->where($db->quoteName('tour_id') . ' = :tourId')
                            ->bind(':tourId', $tourId, ParameterType::INTEGER);

                        $db->setQuery($query)->execute();

                        foreach ($tour['steps'] as $ordering => $step) {
                            $stepRow = (object) array_merge($step, [
                                'tour_id'     => $tourId,
                                'ordering'    => $ordering + 1,
                                'created'     => $now,
                                'created_by'  => $userId,
                                'modified'    => $now,
                                'modified_by' => $userId,
                            ]);

                            $db->insertObject('#__guidedtour_steps', $stepRow, 'id');
                        }

                        $db->transactionCommit();
                    } catch (\Throwable $e) {
                        $db->transactionRollback();

                        throw new \RuntimeException(sprintf('Tour %s konnte nicht gespeichert werden: %s', $tour['uid'], $e->getMessage()), 0, $e);
                    }
                }

                /**
                 * Zugriffsebenen-IDs unterscheiden sich von Website zu Website. Erlaubt sind
                 * eine ID oder der Titel der Zugriffsebene ("Redaktion"). Existiert sie nicht,
                 * fällt die Tour auf "Public" (1) zurück, statt für niemanden sichtbar zu sein.
                 */
                private function resolveAccess(mixed $access, string $uid): int
                {
                    $db    = $this->db;
                    $query = $db->createQuery()
                        ->select($db->quoteName('id'))
                        ->from($db->quoteName('#__viewlevels'));

                    if (is_numeric($access)) {
                        $id = (int) $access;
                        $query->where($db->quoteName('id') . ' = :id')
                            ->bind(':id', $id, ParameterType::INTEGER);
                    } else {
                        $title = trim((string) $access);
                        $query->where($db->quoteName('title') . ' = :title')
                            ->bind(':title', $title);
                    }

                    $found = (int) $db->setQuery($query)->loadResult();

                    if ($found) {
                        return $found;
                    }

                    $this->messages[] = sprintf(
                        'Die Zugriffsebene „%s“ der Tour %s gibt es auf dieser Website nicht, die Tour ist deshalb öffentlich (Public). Bitte in der Tour anpassen.',
                        (string) $access,
                        $uid
                    );

                    return 1;
                }

                /**
                 * Entfernt alle Touren dieses Plugins, deren Kennung nicht in $keep steht,
                 * samt Schritten und gespeichertem Autostart-Zustand der Benutzer.
                 */
                private function removeTours(array $keep): int
                {
                    $db = $this->db;

                    // "_" ist in LIKE ein Platzhalter, deshalb prüfen wir das Präfix zusätzlich in PHP.
                    $like  = self::PREFIX . '%';
                    $query = $db->createQuery()
                        ->select($db->quoteName(['id', 'uid']))
                        ->from($db->quoteName('#__guidedtours'))
                        ->where($db->quoteName('uid') . ' LIKE :prefix')
                        ->bind(':prefix', $like);

                    $ids = [];

                    foreach ($db->setQuery($query)->loadObjectList() as $tour) {
                        if (str_starts_with($tour->uid, self::PREFIX) && !\in_array($tour->uid, $keep, true)) {
                            $ids[] = (int) $tour->id;
                        }
                    }

                    if (!$ids) {
                        return 0;
                    }

                    $profileKeys = array_map(static fn (int $id): string => 'guidedtour.id.' . $id, $ids);

                    $db->setQuery(
                        $db->createQuery()
                            ->delete($db->quoteName('#__guidedtour_steps'))
                            ->whereIn($db->quoteName('tour_id'), $ids)
                    )->execute();

                    $db->setQuery(
                        $db->createQuery()
                            ->delete($db->quoteName('#__guidedtours'))
                            ->whereIn($db->quoteName('id'), $ids)
                    )->execute();

                    $db->setQuery(
                        $db->createQuery()
                            ->delete($db->quoteName('#__user_profiles'))
                            ->whereIn($db->quoteName('profile_key'), $profileKeys, ParameterType::STRING)
                    )->execute();

                    return \count($ids);
                }

                /**
                 * Löscht JSON-Dateien im installierten Plugin, die das neue Paket nicht mehr enthält.
                 */
                private function removeStaleFiles(string $source, string $target): void
                {
                    $current = array_map('basename', glob($source . '/*.json') ?: []);

                    foreach (glob($target . '/*.json') ?: [] as $file) {
                        if (!\in_array(basename($file), $current, true)) {
                            @unlink($file);
                        }
                    }
                }

                private function enablePlugin(): void
                {
                    $db    = $this->db;
                    $query = $db->createQuery()
                        ->update($db->quoteName('#__extensions'))
                        ->set($db->quoteName('enabled') . ' = 1')
                        ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                        ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
                        ->where($db->quoteName('element') . ' = ' . $db->quote('kicktours'));

                    $db->setQuery($query)->execute();
                }
            }
        );
    }
};
