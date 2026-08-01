<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_freecaldav
 *
 * @copyright   (C) 2026 Oliver Oehme
 * @license     GNU General Public License version 3 or later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

?>
<section class="card mb-3">
	<div class="card-body">
		<h2 class="h4"><?php echo Text::_('COM_FREECALDAV_ACTIONS'); ?></h2>
		<button
			type="button"
			class="btn btn-primary"
			onclick="Joomla.submitbutton('config.test')"
			>
			<?php echo Text::_('COM_FREECALDAV_TEST'); ?>
		</button>
	</div>
</section>
