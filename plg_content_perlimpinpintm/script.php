<?php

/**
 * @package      Perlimpinpin TrackMap
 * @author       Perlimpinpin - https://www.perlimpinpin.fr
 * @copyright    Copyright (c) 2026 Perlimpin.fr All rights reserved
 * @license      GNU General Public License version 2 or later; see LICENSE.txt
 */

// Empêche l'accès direct au fichier
\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

/**
 * Script d'installation :
 * - à la première installation (version 3.0.0 ou plus récente, élément « perlimpinpintm »), reprend les réglages, l'état activé/désactivé
 *   et les modèles personnalisés de l'ancien plugin GPX-TrackMap (élément « gpxtm »), puis désactive l'ancien plugin pour que la balise
 *   ne soit pas traitée deux fois (l'ancien plugin n'est jamais supprimé : on le désinstalle soi-même) ;
 * - supprime l'ancien serveur de mise à jour (/files/GPX-TrackMap/) qui reste enregistré après une mise à jour depuis une version
 *   1.15.0 ou antérieure. Sans cela, la même mise à jour apparaît deux fois.
 */
class PlgContentPerlimpinpintmInstallerScript
{
	public function postflight(string $type, $parent): bool
	{
		if (!\in_array($type, ['install', 'update', 'discover_install'], true)) {
			return true;
		}

		// Reprise de l'ancien plugin GPX-TrackMap (élément « gpxtm ») lors de la première installation
		if ($type === 'install') {
			$taken = false;

			try {
				$taken = self::takeOverOldPlugin();
			} catch (\Throwable $e) {
				// La reprise est facultative : une erreur ne doit pas bloquer l'installation
			}

			try {
				self::showNotices($taken);
			} catch (\Throwable $e) {
				// Les avertissements sont facultatifs
			}
		}

		// Numérotation des cartes (mapstyle, maps) changée en 2.27.0 : conversion des réglages déjà enregistrés
		try {
			if ($type === 'install') {
				throw new \RuntimeException('nouvelle installation : rien à convertir');
			}

			$db   = Factory::getContainer()->get(DatabaseInterface::class);
			$q    = $db->getQuery(true)
				->select($db->quoteName(['extension_id', 'params']))
				->from($db->quoteName('#__extensions'))
				->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
				->where($db->quoteName('folder') . ' = ' . $db->quote('content'))
				->where($db->quoteName('element') . ' = ' . $db->quote('perlimpinpintm'));
			$row  = $db->setQuery($q)->loadObject();

			if ($row) {
				$params = json_decode((string) $row->params, true);
				$params = \is_array($params) ? $params : [];

				$fixed = self::fixTagName($params);

				if (!isset($params['mapnum']) || $fixed !== $params) {
					$params = self::convertMapParams($fixed);
					$u      = $db->getQuery(true)
						->update($db->quoteName('#__extensions'))
						->set($db->quoteName('params') . ' = ' . $db->quote(json_encode($params)))
						->where($db->quoteName('extension_id') . ' = ' . (int) $row->extension_id);
					$db->setQuery($u)->execute();
				}
			}
		} catch (\Throwable $e) {
			// La conversion est facultative : une erreur ne doit pas bloquer l'installation
		}

		try {
			$db    = Factory::getContainer()->get(DatabaseInterface::class);
			$query = $db->getQuery(true)
				->select($db->quoteName('update_site_id'))
				->from($db->quoteName('#__update_sites'))
				->where($db->quoteName('location') . ' LIKE ' . $db->quote('%/files/GPX-TrackMap/%'));
			$ids = array_map('intval', (array) $db->setQuery($query)->loadColumn());

			if ($ids) {
				foreach (['#__updates', '#__update_sites_extensions', '#__update_sites'] as $table) {
					$delete = $db->getQuery(true)
						->delete($db->quoteName($table))
						->whereIn($db->quoteName('update_site_id'), $ids);
					$db->setQuery($delete)->execute();
				}
			}
		} catch (\Throwable $e) {
			// Le nettoyage est facultatif : une erreur ne doit pas bloquer l'installation
		}

		return true;
	}

	/**
	 * Reprend les réglages de l'ancien plugin « gpxtm » dans le plugin « perlimpinpintm » et désactive l'ancien.
	 */
	private static function takeOverOldPlugin(): bool
	{
		$db  = Factory::getContainer()->get(DatabaseInterface::class);
		$get = static function (string $element) use ($db) {
			$q = $db->getQuery(true)
				->select($db->quoteName(['extension_id', 'params', 'enabled', 'access', 'ordering']))
				->from($db->quoteName('#__extensions'))
				->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
				->where($db->quoteName('folder') . ' = ' . $db->quote('content'))
				->where($db->quoteName('element') . ' = ' . $db->quote($element));

			return $db->setQuery($q)->loadObject();
		};

		$old = $get('gpxtm');
		$new = $get('perlimpinpintm');

		if (!$old || !$new) {
			return false;
		}

		$params = json_decode((string) $old->params, true);
		$params = \is_array($params) ? $params : [];

		$u = $db->getQuery(true)
			->update($db->quoteName('#__extensions'))
			->set($db->quoteName('enabled') . ' = ' . (int) $old->enabled)
			->set($db->quoteName('access') . ' = ' . (int) $old->access)
			->set($db->quoteName('ordering') . ' = ' . (int) $old->ordering)
			->where($db->quoteName('extension_id') . ' = ' . (int) $new->extension_id);

		if ($params) {
			if (!isset($params['mapnum'])) {
				$params = self::convertMapParams($params);
			}

			$params = self::fixTagName($params);

			$u->set($db->quoteName('params') . ' = ' . $db->quote(json_encode($params)));
		}

		$db->setQuery($u)->execute();

		// L'ancien plugin reconnaît aussi {trackmap} et {gpxtrackmap} : il est désactivé pour éviter un double traitement
		$d = $db->getQuery(true)
			->update($db->quoteName('#__extensions'))
			->set($db->quoteName('enabled') . ' = 0')
			->where($db->quoteName('extension_id') . ' = ' . (int) $old->extension_id);
		$db->setQuery($d)->execute();

		self::copyCustomTemplates();

		return true;
	}

	/**
	 * Avertissements affichés après la première installation de la version 3.0 : ce qui change et ce que cela implique.
	 * Français si l'administration est en français, anglais sinon.
	 */
	private static function showNotices(bool $taken): void
	{
		$app = Factory::getApplication();
		$fr  = strncmp((string) $app->getLanguage()->getTag(), 'fr', 2) === 0;

		if ($fr) {
			$msgs = [
				'<strong>Perlimpinpin TrackMap 3.0 est un nouveau plugin, distinct de GPX-TrackMap</strong> (élément Joomla « perlimpinpintm » au lieu de « gpxtm »). ' . ($taken
					? 'Les réglages, l\'état activé ou désactivé et les modèles personnalisés de GPX-TrackMap ont été repris, et l\'ancien plugin a été <strong>désactivé</strong> (pas supprimé). Vérifiez vos cartes, puis désinstallez l\'ancien plugin GPX-TrackMap (Système > Gérer > Extensions). Ne gardez pas les deux activés : la balise serait traitée deux fois.'
					: 'Aucun ancien plugin GPX-TrackMap n\'a été trouvé : le plugin démarre avec ses réglages par défaut.'),
				'<strong>Ce qui change :</strong> les classes CSS (gpxtm-… devient perlimpinpintm-…), les fichiers CSS et JavaScript (désormais dans /media/perlimpinpintrackmap/), le dossier des modèles personnalisés (/media/perlimpinpintrackmap/tmpl) et l\'adresse du serveur de mises à jour. Si votre thème ou un CSS ou JavaScript personnalisé utilise des classes gpxtm-…, adaptez-le. Videz le cache du site et celui du navigateur.',
				'<strong>Ce qui ne change pas :</strong> les balises {trackmap} et {gpxtrackmap}, leurs variables, vos fichiers GPX et vos photos. La balise par défaut est {trackmap} ; {gpxtrackmap} reste acceptée (réglage « Accepter aussi »).',
				'<strong>Mises à jour :</strong> les sites qui ont encore l\'ancien plugin GPX-TrackMap ne reçoivent pas celui-ci automatiquement. Perlimpinpin TrackMap se met à jour depuis https://www.perlimpinpin.fr/media/Perlimpinpin-TrackMap/updates.xml.',
			];
		} else {
			$msgs = [
				'<strong>Perlimpinpin TrackMap 3.0 is a new plugin, separate from GPX-TrackMap</strong> (Joomla element "perlimpinpintm" instead of "gpxtm"). ' . ($taken
					? 'The settings, the enabled or disabled state and the custom templates of GPX-TrackMap have been taken over, and the old plugin has been <strong>disabled</strong> (not removed). Check your maps, then uninstall the old GPX-TrackMap plugin (System > Manage > Extensions). Do not keep both enabled: the tag would be processed twice.'
					: 'No old GPX-TrackMap plugin was found: the plugin starts with its default settings.'),
				'<strong>What changes:</strong> the CSS classes (gpxtm-… becomes perlimpinpintm-…), the CSS and JavaScript files (now in /media/perlimpinpintrackmap/), the folder of custom templates (/media/perlimpinpintrackmap/tmpl) and the address of the update server. If your theme or a custom CSS or JavaScript uses gpxtm-… classes, adapt it. Clear the site cache and the browser cache.',
				'<strong>What does not change:</strong> the {trackmap} and {gpxtrackmap} tags, their variables, your GPX files and your photos. The default tag is {trackmap}; {gpxtrackmap} is still accepted ("Also accept" setting).',
				'<strong>Updates:</strong> sites that still have the old GPX-TrackMap plugin do not receive this one automatically. Perlimpinpin TrackMap updates from https://www.perlimpinpin.fr/media/Perlimpinpin-TrackMap/updates.xml.',
			];
		}

		foreach ($msgs as $msg) {
			$app->enqueueMessage($msg, 'warning');
		}
	}

	/**
	 * Copie (sans rien supprimer ni écraser) les modèles personnalisés de /media/gpxtm/tmpl/ vers /media/perlimpinpintrackmap/tmpl/.
	 */
	private static function copyCustomTemplates(): void
	{
		$from = JPATH_ROOT . '/media/gpxtm/tmpl';
		$to   = JPATH_ROOT . '/media/perlimpinpintrackmap/tmpl';

		if (!is_dir($from) || is_link($from)) {
			return;
		}

		if (!is_dir($to) && !@mkdir($to, 0755, true) && !is_dir($to)) {
			return;
		}

		foreach ((array) scandir($from) as $name) {
			$name = (string) $name;

			if ($name === '' || $name[0] === '.' || !preg_match('/^[A-Za-z0-9_.\-]+$/', $name)) {
				continue;
			}

			if (is_file($from . '/' . $name) && !is_link($from . '/' . $name) && !file_exists($to . '/' . $name)) {
				@copy($from . '/' . $name, $to . '/' . $name);
			}
		}
	}

	/**
	 * Depuis la 2.39.0, la balise par défaut est {trackmap}. Un réglage « gpxtrackmap » enregistré par une ancienne version
	 * (c'était alors la valeur par défaut) devient « trackmap ». L'ancienne balise reste acceptée tant que « Accepter aussi
	 * {gpxtrackmap} » n'est pas sur Non ; dans ce cas le réglage est laissé tel quel (choix volontaire).
	 */
	public static function fixTagName(array $params): array
	{
		$name = strtolower(trim((string) ($params['tag_name'] ?? '')));

		if (($name === '' || $name === 'gpxtrackmap') && (int) ($params['tag_keep_default'] ?? 1) !== 0) {
			$params['tag_name'] = 'trackmap';
		}

		return $params;
	}

	/**
	 * Anciens numéros de cartes => nouveaux (l'ancien fond « OSMDE », numéro 2, est remplacé par OSM).
	 * Ancien : 0 Satellit, 1 OSM, 2 OSMDE, 3 Open Topo, 4 TopPlusOpen, 5 IGN Satellite, 6 IGN Plan, 7 Pas de carte, 8 Open Sea, 9 Hiking, 10 Cycling.
	 */
	public static function convertMapParams(array $params): array
	{
		$map = [0 => 0, 1 => 1, 2 => 1, 3 => 2, 4 => 3, 5 => 4, 6 => 5, 7 => 6, 8 => 7, 9 => 8, 10 => 9];

		if (isset($params['mapstyle']) && is_numeric($params['mapstyle']) && isset($map[(int) $params['mapstyle']])) {
			$params['mapstyle'] = (string) $map[(int) $params['mapstyle']];
		}

		if (isset($params['maps'])) {
			$list = \is_array($params['maps']) ? $params['maps'] : explode(',', (string) $params['maps']);
			$new  = [];

			foreach ($list as $n) {
				$n = trim((string) $n);

				if ($n !== '' && ctype_digit($n) && isset($map[(int) $n])) {
					$new[$map[(int) $n]] = (string) $map[(int) $n];
				}
			}

			ksort($new);
			$params['maps'] = array_values($new);
		}

		$params['mapnum'] = 1;

		return $params;
	}
}
