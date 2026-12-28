<?php

/**
 * @package      Perlimpinpin TrackMap
 * @author       Perlimpinpin - https://www.perlimpinpin.fr
 * @copyright    Copyright (c) 2026 Perlimpin.fr All rights reserved
 * @license      GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Perlimpinpin\Plugin\Content\Perlimpinpintm\Field;

// Empêche l'accès direct au fichier
\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\Filesystem\Folder;
use Perlimpinpin\Plugin\Content\Perlimpinpintm\Extension\Perlimpinpintm;

/**
 * Liste des modèles (templates) : ceux du plugin et les modèles personnalisés du dossier /media/perlimpinpintrackmap/tmpl/,
 * qui ne sont jamais écrasés par une mise à jour ou une réinstallation.
 */
class TemplateField extends ListField
{
	protected $type = 'Template';

	protected function getOptions(): array
	{
		Factory::getApplication()->getLanguage()->load('plg_content_perlimpinpintm', JPATH_ADMINISTRATOR);

		$options = parent::getOptions();
		$files   = [];

		// Modèles du plugin, puis modèles personnalisés (un fichier de même nom remplace celui du plugin)
		foreach ([JPATH_PLUGINS . '/content/perlimpinpintm/tmpl' => false, JPATH_ROOT . Perlimpinpintm::CUSTOM_TMPL => true] as $dir => $custom) {
			if (!is_dir($dir)) {
				continue;
			}

			foreach ((array) Folder::files($dir, '\.html$') as $file) {
				$files[$file] = $custom || ($files[$file] ?? false);
			}
		}

		ksort($files, SORT_NATURAL | SORT_FLAG_CASE);

		foreach ($files as $name => $custom) {
			$options[] = HTMLHelper::_('select.option', $name, $name . ($custom ? ' ' . Text::_('PERLIMPINPINTM_CUSTOM_MARK') : ''));
		}

		return $options;
	}
}
