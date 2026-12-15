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
            if (!$plugin) {
                $plugin = $modx->newObject('modPlugin');
                $plugin->set('name', 'JevixFilter');
            }
            $plugin->set('description', 'jevix_plugin_filter_desc');
            $plugin->set('static', true);
            $plugin->set('static_file', 'core/components/jevix/elements/plugins/plugin.jevix.php');
            $pluginFile = MODX_CORE_PATH . 'components/jevix/elements/plugins/plugin.jevix.php';
            if (is_file($pluginFile)) {
                $plugin->set('plugincode', trim(str_replace(['<?php', '?>'], '', file_get_contents($pluginFile))));
            }
            // Under OPT_SETUP (transport install context) array-typed
            // fields such as 'properties' are silently not persisted by
            // save() - verified empirically. Toggle it off just for the
            // property assignment + save, then restore the old value.
            $useSetup = $modx->getOption(xPDO::OPT_SETUP, null, false);
            $modx->setOption(xPDO::OPT_SETUP, false);
            $plugin->setProperties([
                [
                    'name' => 'fields',
                    'desc' => 'jevix_plugin_prop_fields',
                    'type' => 'textfield',
                    'value' => 'content',
                    'lexicon' => 'jevix:properties',
                ],
                [
                    'name' => 'preset',
                    'desc' => 'jevix_plugin_prop_preset',
                    'type' => 'textfield',
                    'value' => '',
                    'lexicon' => 'jevix:properties',
                ],
            ]);
            $plugin->save();
            $modx->setOption(xPDO::OPT_SETUP, $useSetup);

            foreach (['OnBeforeDocFormSave', 'OnDocFormSave'] as $eventName) {
                $event = $modx->getObject('modPluginEvent', [
                    'pluginid' => $plugin->get('id'),
                    'event' => $eventName,
                ]);
                if (!$event) {
                    $event = $modx->newObject('modPluginEvent');
                    $event->set('pluginid', $plugin->get('id'));
                    $event->set('event', $eventName);
                    $event->save();
                }
            }
            break;

        case xPDOTransport::ACTION_UNINSTALL:
            break;
    }
}

return true;
