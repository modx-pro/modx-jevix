<?php

$settings = [];

$tmp = [
    'jevix_preset' => [
        'value' => '',
        'xtype' => 'textfield',
        'namespace' => 'jevix',
        'area' => 'default',
    ],
];

foreach ($tmp as $k => $v) {
    /** @var modSystemSetting $setting */
    $setting = $modx->newObject('modSystemSetting');
    $setting->fromArray(array_merge(['key' => $k], $v), '', true, true);
    $settings[] = $setting;
}

return $settings;
