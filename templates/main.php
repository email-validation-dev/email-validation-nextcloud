<?php
/** @var array $_ */
/** @var \OCP\IL10N $l */
?>
<div id="app-content">
	<div id="evorg" class="evorg"
		data-base="<?php p($_['base']); ?>"
		data-dav="<?php p($_['dav']); ?>"
		data-forms-url="<?php p($_['formsUrl']); ?>"
		data-forms="<?php p($_['forms'] ? 'yes' : 'no'); ?>">
		<h2>Email Validation</h2>
		<?php if (!$_['allowed']) { ?>
			<p>Your administrator has not opened this app for you.</p>
		<?php } elseif (!$_['ready']) { ?>
			<p>No API key is set yet. An administrator adds it under <strong>Administration settings</strong>, <strong>Email Validation</strong>.</p>
		<?php } elseif ($_['region'] === '') { ?>
			<p>Nothing is checked: the saved region is neither US nor EU. An administrator chooses one under <strong>Administration settings</strong>, <strong>Email Validation</strong>.</p>
		<?php } else { ?>
			<p>
				Addresses are checked by email-validation.org<?php p(['us' => '', 'eu' => ', in the EU'][$_['region']]); ?>.
				Each check uses at most one credit. You always see the highest cost before anything is checked.
			</p>
		<?php } ?>
	</div>
</div>
