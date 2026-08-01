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

$activeClass = $this->status['active'] ? 'is-active' : 'is-warning';
?>
<section class="freecaldav-status <?php echo $activeClass; ?>" role="status">
	<div class="freecaldav-status-main">
		<span class="freecaldav-status-dot" aria-hidden="true"></span>
		<div>
			<span class="freecaldav-eyebrow"><?php echo Text::_('COM_FREECALDAV_STATUS'); ?></span>
			<h2 class="h3 mb-1">
				<?php echo $this->status['active']
					? Text::_('COM_FREECALDAV_SERVICE_READY')
					: Text::_('COM_FREECALDAV_SERVICE_NEEDS_ATTENTION'); ?>
			</h2>
			<p class="mb-0">
				DPCalendar <?php echo htmlspecialchars(
					(string) $this->status['calendarExtensionVersion']
				); ?>
			</p>
		</div>
	</div>
	<div class="freecaldav-metrics">
		<div>
			<strong><?php echo (int) $this->status['calendarCount']; ?></strong>
			<span><?php echo Text::_('COM_FREECALDAV_RELEASED'); ?></span>
		</div>
		<div>
			<strong><?php echo (int) $this->status['profileCount']; ?></strong>
			<span><?php echo Text::_('COM_FREECALDAV_PROFILES'); ?></span>
		</div>
		<div>
			<strong><?php echo (int) $this->status['tokenCount']; ?></strong>
			<span><?php echo Text::_('COM_FREECALDAV_DEVICE_TOKENS'); ?></span>
		</div>
	</div>
	<?php
	echo $this->status['message'] !== ''
		? '<p class="freecaldav-status-message mb-0">'
			. htmlspecialchars((string) $this->status['message']) . '</p>'
		: '';
	?>
</section>
