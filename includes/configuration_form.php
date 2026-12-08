<?php if (!defined('APP_BASE')) exit; ?>
<section class="configuration-card<?= $settingsPane ? ' settings-section' : '' ?>" id="configuration-general">
<?php if ($settingsPane): ?><h2>System</h2><?php else: ?><header class="configuration-heading"><h1>System Configuration</h1></header><?php endif; ?>
<?php showErrors($configurationErrors); ?>
<form method="post" enctype="multipart/form-data" action="<?= APP_BASE ?>/admin/configuration/index.php<?= $settingsPane ? '?settings=1' : '' ?>" data-configuration-form>
<?php csrfField(); ?>
<?php if (!$settingsPane): ?><section class="configuration-section"><h2>General</h2><?php endif; ?>
<div class="settings-logo-control"><span>System logo</span><div>
<?php $logoUrl = systemImageUrl('logo'); ?>
<img data-settings-logo-preview <?= $logoUrl ? 'src="'.e($logoUrl).'"' : 'hidden' ?> width="56" height="56" style="object-fit:contain" alt="System logo">
<label class="btn btn-secondary" for="system-logo">Choose logo</label><input id="system-logo" type="file" name="logo" accept="image/jpeg,image/png,image/webp" aria-describedby="system-logo-help">
<small id="system-logo-help">JPG, PNG or WebP · Up to 5 MB</small></div></div>
<label class="configuration-name" for="system-name">System name<input id="system-name" name="system_name" maxlength="100" required value="<?= e($configurationErrors ? inputText('system_name') : $settings['system_name']) ?>" aria-describedby="system-name-error"><span class="settings-field-error" id="system-name-error" hidden></span></label>
<?php if (!$settingsPane): ?></section><section class="configuration-section"><h2>Location</h2><?php endif; ?>
<div class="configuration-field-grid configuration-location-fields">
<label>Property address<input name="location_address" maxlength="255" required value="<?= e($settings['location_address']) ?>" aria-describedby="location-address-error"><span class="settings-field-error" id="location-address-error" hidden></span></label>
<label>City<input name="location_city" maxlength="100" required value="<?= e($settings['location_city']) ?>" aria-describedby="location-city-error"><span class="settings-field-error" id="location-city-error" hidden></span></label>
</div><?php if (!$settingsPane): ?></section><?php endif; ?>
<footer class="configuration-actions"><a class="<?= $settingsPane ? 'settings-landing-link' : 'btn btn-secondary' ?>" href="<?= APP_BASE ?>/landing.php" target="_blank" rel="noopener">View landing page <span aria-hidden="true">↗</span></a><div class="configuration-save-actions"><span data-configuration-status role="status"></span><button type="submit" data-save-configuration>Save changes</button></div></footer>
</form>
</section>
<script src="<?= APP_BASE ?>/assets/js/configuration.js?v=<?= filemtime(__DIR__.'/../assets/js/configuration.js') ?>" defer></script>
