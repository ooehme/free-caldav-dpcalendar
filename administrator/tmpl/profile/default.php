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

$profileId = (int) ($this->profile['id'] ?? 0);
$username = htmlspecialchars((string) ($this->profile['username'] ?? ''));
$profileCalendarIds = array_map(
	'intval',
	(array) ($this->profile['calendar_ids'] ?? [])
);

// The mixed PHP/HTML control flow below is clearer in template indentation.
// phpcs:disable
?>
<div class="com-freecaldav">
	<form
		action="<?php echo Route::_('index.php?option=com_freecaldav&view=profile&id=' . $profileId); ?>"
		method="post"
		name="adminForm"
		id="adminForm"
		>
		<?php if ($this->newToken !== null)
		{ ?>
			<section class="freecaldav-secret mb-4" aria-labelledby="new-token-title">
				<div>
					<span class="freecaldav-eyebrow">
						<?php echo Text::_('COM_FREECALDAV_DEVICE_TOKEN_READY'); ?>
					</span>
					<h2 id="new-token-title" class="h4 mb-1">
						<?php echo htmlspecialchars((string) $this->newToken['name']); ?>
					</h2>
					<p class="mb-3">
						<?php echo Text::_('COM_FREECALDAV_DEVICE_TOKEN_COPY_NOW'); ?>
					</p>
				</div>
				<div class="freecaldav-credentials">
					<div>
						<span><?php echo Text::_('COM_FREECALDAV_USERNAME'); ?></span>
						<code><?php echo $username; ?></code>
					</div>
					<div>
						<span><?php echo Text::_('COM_FREECALDAV_PASSWORD_TOKEN'); ?></span>
						<div class="input-group">
							<input
								id="freecaldav-new-token"
								type="text"
								class="form-control font-monospace"
								readonly
								value="<?php echo htmlspecialchars((string) $this->newToken['token']); ?>"
							>
							<button
								type="button"
								class="btn btn-dark"
								onclick="navigator.clipboard.writeText(document.getElementById('freecaldav-new-token').value)"
								>
								<?php echo Text::_('COM_FREECALDAV_COPY'); ?>
							</button>
						</div>
					</div>
				</div>
			</section>
		<?php } ?>

		<div class="row g-4">
			<div class="col-xl-5">
				<section class="card freecaldav-panel h-100">
					<div class="card-body">
						<span class="freecaldav-eyebrow">
							<?php echo Text::_('COM_FREECALDAV_PROFILE'); ?>
						</span>
						<h2 class="h4">
							<?php echo Text::_('COM_FREECALDAV_PROFILE_DETAILS'); ?>
						</h2>
						<p class="text-body-secondary">
							<?php echo Text::_('COM_FREECALDAV_PROFILE_DETAILS_DESC'); ?>
						</p>
						<?php echo $this->form->renderFieldset('profile'); ?>

						<?php if ($profileId > 0)
						{ ?>
							<hr>
							<button
								type="button"
								class="btn btn-outline-danger"
								onclick="
									if (confirm('<?php echo Text::_('COM_FREECALDAV_PROFILE_DELETE_CONFIRM'); ?>')) {
										Joomla.submitbutton('profile.delete');
									}
								"
								>
								<?php echo Text::_('COM_FREECALDAV_PROFILE_DELETE'); ?>
							</button>
						<?php } ?>
					</div>
				</section>
			</div>

			<div class="col-xl-7">
				<?php if ($profileId < 1)
				{ ?>
					<section class="card freecaldav-panel">
						<div class="card-body freecaldav-empty">
							<span class="icon-lock" aria-hidden="true"></span>
							<h2 class="h4">
								<?php echo Text::_('COM_FREECALDAV_DEVICE_TOKENS'); ?>
							</h2>
							<p><?php echo Text::_('COM_FREECALDAV_PROFILE_SAVE_FIRST'); ?></p>
						</div>
					</section>
				<?php }
				else
				{ ?>
					<section class="card freecaldav-panel mb-4">
						<div class="card-body">
							<div class="d-flex flex-wrap justify-content-between gap-3 mb-3">
								<div>
									<span class="freecaldav-eyebrow">
										<?php echo Text::_('COM_FREECALDAV_NEW_DEVICE'); ?>
									</span>
									<h2 class="h4 mb-1">
										<?php echo Text::_('COM_FREECALDAV_DEVICE_TOKEN_GENERATE'); ?>
									</h2>
									<p class="text-body-secondary mb-0">
										<?php echo Text::_('COM_FREECALDAV_DEVICE_TOKEN_DESC'); ?>
									</p>
								</div>
								<span class="badge text-bg-light align-self-start">
									<?php echo Text::_('COM_FREECALDAV_TOKEN_ONCE'); ?>
								</span>
							</div>

							<label class="form-label" for="token-name">
								<?php echo Text::_('COM_FREECALDAV_DEVICE_NAME'); ?>
							</label>
							<input
								id="token-name"
								name="token_name"
								type="text"
								class="form-control mb-4"
								maxlength="190"
								placeholder="<?php echo Text::_('COM_FREECALDAV_DEVICE_NAME_PLACEHOLDER'); ?>"
							>

							<fieldset>
								<legend class="h6">
									<?php echo Text::_('COM_FREECALDAV_DEVICE_CALENDARS'); ?>
								</legend>
								<p class="form-text">
									<?php echo Text::_('COM_FREECALDAV_DEVICE_CALENDARS_DESC'); ?>
								</p>
								<div class="freecaldav-permissions">
									<?php foreach ($profileCalendarIds as $calendarId)
									{
										$capabilities = $this->calendarCapabilities[$calendarId] ?? null;
										$editLabel = $capabilities === null
											? 'COM_FREECALDAV_ACL_NONE'
											: ($capabilities['edit']
												? 'COM_FREECALDAV_ACL_ALL'
												: ($capabilities['edit_own']
													? 'COM_FREECALDAV_ACL_OWN'
													: 'COM_FREECALDAV_ACL_NONE'));
										$deleteLabel = $capabilities !== null
											&& $capabilities['delete']
											? 'COM_FREECALDAV_ACL_ALL'
											: 'COM_FREECALDAV_ACL_NONE';
									?>
										<div class="freecaldav-permission-row">
											<div class="form-check">
												<input
													id="token-calendar-<?php echo $calendarId; ?>"
													name="token_calendar_ids[]"
													type="checkbox"
													class="form-check-input"
													value="<?php echo $calendarId; ?>"
													checked
												>
												<label
													class="form-check-label"
													for="token-calendar-<?php echo $calendarId; ?>"
													>
													<?php echo htmlspecialchars($this->calendarNames[$calendarId] ?? ('#' . $calendarId)); ?>
												</label>
												<small class="d-block text-body-secondary mt-1">
											<?php echo Text::_('COM_FREECALDAV_CALENDAR_EXTENSION_ACL'); ?>:
													<?php echo Text::_('COM_FREECALDAV_ACL_CREATE'); ?>
													<?php echo Text::_($capabilities !== null && $capabilities['create']
														? 'JYES'
														: 'JNO'); ?> ·
													<?php echo Text::_('COM_FREECALDAV_ACL_EDIT'); ?>
													<?php echo Text::_($editLabel); ?> ·
													<?php echo Text::_('COM_FREECALDAV_ACL_DELETE'); ?>
													<?php echo Text::_($deleteLabel); ?>
												</small>
											</div>
											<div
												class="freecaldav-mode-toggle"
												role="group"
												aria-label="<?php echo Text::_('COM_FREECALDAV_PERMISSION'); ?>"
												>
												<input
													id="token-calendar-<?php echo $calendarId; ?>-ro"
													name="token_calendar_permissions[<?php echo $calendarId; ?>]"
													type="radio"
													value="ro"
													checked
												>
												<label for="token-calendar-<?php echo $calendarId; ?>-ro">
													<?php echo Text::_('COM_FREECALDAV_PERMISSION_RO'); ?>
												</label>
												<input
													id="token-calendar-<?php echo $calendarId; ?>-rw"
													name="token_calendar_permissions[<?php echo $calendarId; ?>]"
													type="radio"
													value="rw"
												>
												<label for="token-calendar-<?php echo $calendarId; ?>-rw">
													<?php echo Text::_('COM_FREECALDAV_PERMISSION_RW'); ?>
												</label>
											</div>
										</div>
									<?php } ?>
								</div>
							</fieldset>

							<button
								type="button"
								class="btn btn-primary mt-4"
								onclick="Joomla.submitbutton('profile.generateToken')"
								>
								<span class="icon-key" aria-hidden="true"></span>
								<?php echo Text::_('COM_FREECALDAV_DEVICE_TOKEN_GENERATE'); ?>
							</button>
						</div>
					</section>

					<section class="card freecaldav-panel">
						<div class="card-body">
							<div class="d-flex justify-content-between align-items-center gap-3 mb-3">
								<div>
									<span class="freecaldav-eyebrow">
										<?php echo Text::_('COM_FREECALDAV_ACCESS'); ?>
									</span>
									<h2 class="h4 mb-0">
										<?php echo Text::_('COM_FREECALDAV_DEVICE_TOKENS'); ?>
									</h2>
								</div>
								<span class="badge rounded-pill text-bg-primary">
									<?php echo count($this->tokens); ?>
								</span>
							</div>

							<?php if ($this->tokens === [])
							{ ?>
								<div class="freecaldav-empty freecaldav-empty-compact">
									<p><?php echo Text::_('COM_FREECALDAV_NO_DEVICE_TOKENS'); ?></p>
								</div>
							<?php }
							else
							{ ?>
								<div class="table-responsive">
									<table class="table align-middle mb-0">
										<thead>
											<tr>
												<th><?php echo Text::_('COM_FREECALDAV_DEVICE'); ?></th>
												<th><?php echo Text::_('COM_FREECALDAV_PERMISSIONS'); ?></th>
												<th><?php echo Text::_('COM_FREECALDAV_LAST_USED'); ?></th>
												<th class="text-end">
													<span class="visually-hidden"><?php echo Text::_('COM_FREECALDAV_ACTIONS'); ?></span>
												</th>
											</tr>
										</thead>
										<tbody>
											<?php foreach ($this->tokens as $token)
											{ ?>
												<tr>
													<td>
														<strong><?php echo htmlspecialchars((string) $token['name']); ?></strong>
														<small class="d-block text-body-secondary">
															<?php echo HTMLHelper::_('date', $token['created'], Text::_('DATE_FORMAT_LC5'), 'UTC'); ?>
														</small>
													</td>
													<td>
														<div class="d-flex flex-wrap gap-1">
															<?php foreach ((array) $token['calendar_permissions'] as $calendarId => $permission)
															{ ?>
																<span class="badge freecaldav-calendar-badge">
																	<?php echo htmlspecialchars($this->calendarNames[(int) $calendarId] ?? ('#' . $calendarId)); ?>
																	· <?php echo strtoupper((string) $permission); ?>
																</span>
															<?php } ?>
														</div>
													</td>
													<td>
														<?php echo $token['last_used']
															? HTMLHelper::_('date', $token['last_used'], Text::_('DATE_FORMAT_LC5'), 'UTC')
															: Text::_('COM_FREECALDAV_NEVER'); ?>
													</td>
													<td class="text-end">
														<button
															type="button"
															class="btn btn-sm btn-outline-danger"
															data-token-id="<?php echo (int) $token['id']; ?>"
															onclick="
																if (confirm('<?php echo Text::_('COM_FREECALDAV_DEVICE_TOKEN_REVOKE_CONFIRM'); ?>')) {
																	document.getElementById('freecaldav-token-id').value =
																		this.dataset.tokenId;
																	Joomla.submitbutton('profile.revokeToken');
																}
															"
															>
															<?php echo Text::_('COM_FREECALDAV_REVOKE'); ?>
														</button>
													</td>
												</tr>
											<?php } ?>
										</tbody>
									</table>
								</div>
							<?php } ?>
						</div>
					</section>
				<?php } ?>
			</div>
		</div>

		<input type="hidden" name="id" value="<?php echo $profileId; ?>">
		<input id="freecaldav-token-id" type="hidden" name="token_id" value="0">
		<input type="hidden" name="task" value="">
		<?php echo HTMLHelper::_('form.token'); ?>
	</form>
</div>
