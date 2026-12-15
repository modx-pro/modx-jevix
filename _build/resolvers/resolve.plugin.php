<?php
/** @var xPDOTransport $transport */
/** @var array $options */
/** @var modX $modx */
if ($transport->xpdo) {
    $modx =& $transport->xpdo;
    switch ($options[xPDOTransport::PACKAGE_ACTION]) {
        case xPDOTransport::ACTION_INSTALL:
        case xPDOTransport::ACTION_UPGRADE:
            $plugin = $modx->getObject('modPlugin', ['name' => 'JevixFilter']);
            $isNew = !$plugin;
            if ($isNew) {
                $plugin = $modx->newObject('modPlugin');
                $plugin->set('name', 'JevixFilter');
            }
            // Preserve user-configured property values across upgrades.
            $existingProps = $isNew ? [] : $plugin->getProperties();
            $fieldsValue = isset($existingProps['fields']) ? $existingProps['fields'] : 'content';
            $presetValue = isset($existingProps['preset']) ? $existingProps['preset'] : '';

            $plugin->set('description', 'jevix_plugin_filter_desc');
            $plugin->set('static', true);
            $plugin->set('static_file', 'core/components/jevix/elements/plugins/plugin.jevix.php');
            $pluginFile = MODX_CORE_PATH . 'components/jevix/elements/plugins/plugin.jevix.php';
            if (!is_file($pluginFile)) {
                $modx->log(modX::LOG_LEVEL_ERROR, 'JevixFilter plugin file not found at ' . $pluginFile . '; aborting plugin registration.');

                return false;
            }
            $plugin->set('plugincode', trim(str_replace(['<?php', '?>'], '', file_get_contents($pluginFile))));

            // Under OPT_SETUP (transport install context) array-typed
            // fields such as 'properties' are silently not persisted by
            // save() - verified empirically. Toggle it off just for the
            // property assignment + save, then restore the old value.
            $useSetup = $modx->getOption(xPDO::OPT_SETUP, null, false);
            $modx->setOption(xPDO::OPT_SETUP, false);
            try {
                $plugin->setProperties([
                    [
                        'name' => 'fields',
                        'desc' => 'jevix_plugin_prop_fields',
                        'type' => 'textfield',
                        'value' => $fieldsValue,
                        'lexicon' => 'jevix:properties',
                    ],
                    [
                        'name' => 'preset',
                        'desc' => 'jevix_plugin_prop_preset',
                        'type' => 'textfield',
                        'value' => $presetValue,
                        'lexicon' => 'jevix:properties',
                    ],
                ]);
                $saved = $plugin->save();
            } finally {
                $modx->setOption(xPDO::OPT_SETUP, $useSetup);
            }
            if (!$saved || !$plugin->get('id')) {
                $modx->log(modX::LOG_LEVEL_ERROR, 'JevixFilter plugin could not be saved during package install.');

                return false;
            }

            foreach (['OnBeforeDocFormSave', 'OnDocFormSave'] as $eventName) {
                $event = $modx->getObject('modPluginEvent', [
                    'pluginid' => $plugin->get('id'),
                    'event' => $eventName,
                ]);
                if (!$event) {
                    $event = $modx->newObject('modPluginEvent');
                    $event->set('pluginid', $plugin->get('id'));
                    $event->set('event', $eventName);
                    if (!$event->save()) {
                        $modx->log(modX::LOG_LEVEL_ERROR, 'JevixFilter plugin event ' . $eventName . ' could not be saved during package install.');

                        return false;
                    }
                }
            }
            break;

        case xPDOTransport::ACTION_UNINSTALL:
            // Disable rather than delete: user plugin properties and
            // event registrations stay intact for a possible reinstall.
            $plugin = $modx->getObject('modPlugin', ['name' => 'JevixFilter']);
            if ($plugin) {
                $plugin->set('disabled', true);
                $plugin->save();
            }
            break;
    }
}

return true;
