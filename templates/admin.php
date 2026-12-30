<?php
/** @var array $_ */
?>
<div id="evorg-admin" class="section evorg" data-url="<?php p($_['url']); ?>">
	<h2>Email Validation</h2>
	<p>
		This app checks email addresses with the paid service email-validation.org. Each check uses at most one credit of the
		account the key belongs to. The address goes to the service, and nothing else about the person.
	</p>
	<form>
		<label>API key
			<input type="password" id="evorg-api-key" autocomplete="off" spellcheck="false" placeholder="<?php p($_['hasKey'] ? 'A key is saved' : 'ev_live_…'); ?>">
		</label>
		<p class="evorg-hint">It needs the permissions Validate addresses, Bulk lists, and Read balance and usage. Give it a daily credit cap.</p>
		<label>Where addresses are checked
			<select name="region">
				<?php if ($_['region'] === '') { ?>
					<option value="" selected>Choose one (nothing is checked until then)</option>
				<?php } ?>
				<?php foreach (['us' => 'United States', 'eu' => 'European Union'] as $region => $name) { ?>
					<option value="<?php p($region); ?>"<?php p($region === $_['region'] ? ' selected' : ''); ?>><?php p($name); ?></option>
				<?php } ?>
			</select>
		</label>
		<label>Who may use it, besides administrators
			<select name="group">
				<option value="">Nobody else</option>
				<?php foreach ($_['groups'] as $group) { ?>
					<option value="<?php p($group['id']); ?>"<?php p($group['id'] === $_['group'] ? ' selected' : ''); ?>><?php p($group['name']); ?></option>
				<?php } ?>
			</select>
		</label>
		<label>Credits one person can use in a day
			<input type="number" name="dayLimit" min="0" max="10000000" value="<?php p((string)$_['dayLimit']); ?>">
		</label>
		<p class="evorg-hint">Checks of a person's own forms count too. With 0, nobody can check anything.</p>
		<label class="evorg-check"><input type="checkbox" name="stopOnRemove"<?php p($_['stopOnRemove'] ? ' checked' : ''); ?>> Stop on remove</label>
		<p class="evorg-hint">Also flags addresses that work but harm a sender, such as known spam traps and people who often complain.</p>
		<label class="evorg-check"><input type="checkbox" name="buttons"<?php p($_['buttons'] ? ' checked' : ''); ?>> Show our button in Mail and Contacts</label>
		<p>
			<button type="submit" class="primary">Save</button>
			<button type="button" name="test"<?php p($_['hasKey'] ? '' : ' disabled'); ?>>Test the key (free)</button>
			<button type="button" name="remove"<?php p($_['hasKey'] ? '' : ' disabled'); ?>>Delete the key</button>
		</p>
		<p role="status" class="evorg-status"></p>
	</form>
</div>
