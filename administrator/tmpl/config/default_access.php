<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_freecaldav
 *
 * @copyright   (C) 2026 Oliver Oehme
 * @license     GNU General Public License version 3 or later
 */

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

// The mixed PHP/HTML control flow below is clearer in template indentation.
// phpcs:disable
?>
<section class="card freecaldav-panel freecaldav-access mt-4">
	<div class="card-body">
		<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
			<div>
				<span class="freecaldav-eyebrow">
					<?php echo Text::_('COM_FREECALDAV_ACCESS'); ?>
				</span>
				<h2 class="h3 mb-1"><?php echo Text::_('COM_FREECALDAV_PROFILES'); ?></h2>
				<p class="text-body-secondary mb-0">
					<?php echo Text::_('COM_FREECALDAV_PROFILES_DESC'); ?>
				</p>
			</div>
			<a
				class="btn btn-primary"
				href="<?php echo Route::_('index.php?option=com_freecaldav&view=profile'); ?>"
				>
				<span class="icon-plus" aria-hidden="true"></span>
				<?php echo Text::_('COM_FREECALDAV_PROFILE_NEW'); ?>
			</a>
		</div>

		<?php if ($this->profiles === [])
		{ ?>
			<div class="freecaldav-empty">
				<span class="icon-users" aria-hidden="true"></span>
				<h3 class="h5"><?php echo Text::_('COM_FREECALDAV_NO_PROFILES'); ?></h3>
				<p><?php echo Text::_('COM_FREECALDAV_NO_PROFILES_DESC'); ?></p>
			</div>
		<?php }
		else
		{ ?>
			<div class="table-responsive">
				<table class="table align-middle mb-0">
					<thead>
						<tr>
							<th><?php echo Text::_('COM_FREECALDAV_PROFILE'); ?></th>
							<th><?php echo Text::_('COM_FREECALDAV_PROFILE_CALENDARS_LABEL'); ?></th>
							<th><?php echo Text::_('COM_FREECALDAV_DEVICE_TOKENS'); ?></th>
							<th><?php echo Text::_('JSTATUS'); ?></th>
							<th class="text-end">
								<span class="visually-hidden"><?php echo Text::_('COM_FREECALDAV_ACTIONS'); ?></span>
							</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($this->profiles as $profile)
						{
							$tokens = (array) $profile['tokens'];
							$lastUsed = '';

							foreach ($tokens as $token)
							{
								if ((string) ($token['last_used'] ?? '') > $lastUsed)
								{
									$lastUsed = (string) $token['last_used'];
								}
							}
							?>
							<tr>
								<td>
									<div class="d-flex align-items-center gap-2">
										<span class="freecaldav-avatar" aria-hidden="true">
											<?php echo htmlspecialchars(mb_strtoupper(mb_substr((string) ($profile['user_name'] ?: '?'), 0, 1))); ?>
										</span>
										<div>
											<strong>
												<?php echo htmlspecialchars((string) ($profile['name'] ?: $profile['user_name'])); ?>
											</strong>
											<small class="d-block text-body-secondary">
												<?php echo htmlspecialchars((string) $profile['username']); ?>
											</small>
										</div>
									</div>
								</td>
								<td>
									<div class="d-flex flex-wrap gap-1">
										<?php foreach ((array) $profile['calendar_ids'] as $calendarId)
										{ ?>
											<span class="badge freecaldav-calendar-badge">
												<?php echo htmlspecialchars($this->calendarNames[(int) $calendarId] ?? ('#' . $calendarId)); ?>
											</span>
										<?php } ?>
									</div>
								</td>
								<td>
									<strong><?php echo count($tokens); ?></strong>
									<?php if ($lastUsed !== '')
									{ ?>
										<small class="d-block text-body-secondary">
											<?php echo Text::_('COM_FREECALDAV_LAST_USED'); ?>:
											<?php echo HTMLHelper::_('date', $lastUsed, Text::_('DATE_FORMAT_LC5'), 'UTC'); ?>
										</small>
									<?php } ?>
								</td>
								<td>
									<?php if ((bool) $profile['enabled'] && !(bool) $profile['block'])
									{ ?>
										<span class="badge text-bg-success">
											<?php echo Text::_('JENABLED'); ?>
										</span>
									<?php }
									else
									{ ?>
										<span class="badge text-bg-secondary">
											<?php echo Text::_('JDISABLED'); ?>
										</span>
									<?php } ?>
								</td>
								<td class="text-end">
									<a
										class="btn btn-sm btn-outline-primary"
										href="<?php echo Route::_('index.php?option=com_freecaldav&view=profile&id=' . (int) $profile['id']); ?>"
										>
										<?php echo Text::_('JACTION_EDIT'); ?>
									</a>
								</td>
							</tr>
						<?php } ?>
					</tbody>
				</table>
			</div>
		<?php } ?>
	</div>
</section>
