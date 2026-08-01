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

$endpoint = htmlspecialchars((string) $this->status['rewriteEndpoint']);
?>
<section class="card freecaldav-panel">
	<div class="card-body">
		<h2 class="h4"><?php echo Text::_('COM_FREECALDAV_CLIENTS'); ?></h2>
		<p><?php echo Text::_('COM_FREECALDAV_CLIENTS_INTRO'); ?></p>
		<label class="form-label" for="freecaldav-client-url">
			Thunderbird, Apple Kalender, DAVx⁵
		</label>
		<div class="input-group freecaldav-copy">
			<input
				id="freecaldav-client-url"
				class="form-control"
				type="text"
				readonly
				value="<?php echo $endpoint; ?>"
			>
			<button
				class="btn btn-outline-secondary"
				type="button"
				onclick="navigator.clipboard.writeText(
					document.getElementById('freecaldav-client-url').value
				)"
				>
				<?php echo Text::_('COM_FREECALDAV_COPY'); ?>
			</button>
		</div>
		<p class="form-text"><?php echo Text::_('COM_FREECALDAV_CLIENT_CREDENTIALS'); ?></p>
	</div>
</section>
