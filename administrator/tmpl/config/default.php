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

?>
<div class="com-freecaldav">
	<?php echo $this->loadTemplate('status'); ?>
	<?php echo $this->loadTemplate('access'); ?>

	<form
		action="<?php echo Route::_('index.php?option=com_freecaldav&view=config'); ?>"
		method="post"
		name="adminForm"
		id="adminForm"
		>
		<div class="row g-4 mt-0">
			<div class="col-xl-7">
				<section class="card freecaldav-panel h-100">
					<div class="card-body">
						<span class="freecaldav-eyebrow">
							<?php echo Text::_('COM_FREECALDAV_SETTINGS'); ?>
						</span>
						<h2 class="h4"><?php echo Text::_('COM_FREECALDAV_SERVICE_SETTINGS'); ?></h2>
						<?php echo $this->form->renderFieldset('service'); ?>
						<hr>
						<h3 class="h5"><?php echo Text::_('COM_FREECALDAV_FIELDSET_SECURITY'); ?></h3>
						<?php echo $this->form->renderFieldset('security'); ?>
						<details class="freecaldav-advanced">
							<summary><?php echo Text::_('COM_FREECALDAV_FIELDSET_ADVANCED'); ?></summary>
							<div class="pt-3">
								<?php echo $this->form->renderFieldset('advanced'); ?>
							</div>
						</details>
					</div>
				</section>
			</div>
			<div class="col-xl-5">
				<?php echo $this->loadTemplate('actions'); ?>
				<?php echo $this->loadTemplate('clients'); ?>
			</div>
		</div>

		<input type="hidden" name="task" value="">
		<?php echo HTMLHelper::_('form.token'); ?>
	</form>
</div>
