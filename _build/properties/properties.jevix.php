<?php

$properties = [];

$tmp = [
    'input' => [
        'type' => 'textfield',
        'value' => '',
    ],
    'debug' => [
        'type' => 'combo-boolean',
        'value' => false,
    ],
    'logErrors' => [
        'type' => 'combo-boolean',
        'value' => false,
    ],
    'escapeTags' => [
        'type' => 'combo-boolean',
        'value' => false,
    ],
    'preset' => [
        'type' => 'textfield',
        'value' => '',
    ],

    'cfgAllowTagParams' => [
        'type' => 'textarea',
        'value' => '{"a":{"0":"title","1":"href","target":["_blank","_self","_parent","_top"],"rel":"#text"},"img":{"0":"src","alt":"#text","1":"title","width":"#int","height":"#int"},"td":{"colspan":"#int","rowspan":"#int"},"th":{"colspan":"#int","rowspan":"#int","scope":["row","col","rowgroup","colgroup"]},"col":{"span":"#int"},"colgroup":{"span":"#int"}}',
    ],
    'cfgAllowTags' => [
        'type' => 'textarea',
        'value' => 'p,a,img,i,b,u,em,strong,nobr,li,ol,ul,sup,abbr,pre,acronym,blockquote,h1,h2,h3,h4,h5,h6,cut,br,code,table,thead,tbody,tfoot,caption,colgroup,col,tr,th,td,video,hr',
    ],

    'cfgSetAutoBrMode' => [
        'type' => 'combo-boolean',
        'value' => true,
    ],
    'cfgSetAutoLinkMode' => [
        'type' => 'combo-boolean',
        'value' => true,
    ],

    'cfgSetAutoReplace' => [
        'type' => 'textarea',
        'value' => '[["+/-","(c)","(с)","(r)","(C)","(С)","(R)"],["±","©","©","®","©","©","®"]]',
    ],
    'cfgSetAutoPregReplace' => [
        'type' => 'textarea',
        'value' => '[["\\/<video[^>]*>\\\\s*(?:https?:\\\\\\/\\\\\\/)?(?:(?:www|m|music)\\\\.)?youtube\\\\.com\\\\\\/(?:watch\\\\?(?:[^&]+&(?:amp;)?)*v=|shorts\\\\\\/|embed\\\\\\/)([a-zA-Z0-9_\\\\-]+)(?:[?&#\\\\\\/][^<]*)?\\\\s*<\\\\\\/video>\\/Ui","\\/<video[^>]*>\\\\s*(?:https?:\\\\\\/\\\\\\/)?(?:www\\\\.)?youtu\\\\.be\\\\\\/([a-zA-Z0-9_\\\\-]+)(?:[?&#\\\\\\/][^<]*)?\\\\s*<\\\\\\/video>\\/Ui"],["<iframe width=\\"700\\" height=\\"394\\" src=\\"https:\\/\\/www.youtube.com\\/embed\\/$1\\" allow=\\"accelerometer; autoplay; encrypted-media; picture-in-picture\\" allowfullscreen title=\\"YouTube video player\\" loading=\\"lazy\\" referrerpolicy=\\"strict-origin-when-cross-origin\\"><\\/iframe>","<iframe width=\\"700\\" height=\\"394\\" src=\\"https:\\/\\/www.youtube.com\\/embed\\/$1\\" allow=\\"accelerometer; autoplay; encrypted-media; picture-in-picture\\" allowfullscreen title=\\"YouTube video player\\" loading=\\"lazy\\" referrerpolicy=\\"strict-origin-when-cross-origin\\"><\\/iframe>"]]',
    ],

    'cfgSetTagChilds' => [
        'type' => 'textarea',
        'value' => '[["ul",["li"],false,true],["ol",["li"],false,true],["table",["caption","colgroup","tr","thead","tbody","tfoot"],false,true],["colgroup",["col"],false,true],["thead",["tr"],false,true],["tbody",["tr"],false,true],["tfoot",["tr"],false,true],["tr",["td","th"],false,true]]',
    ],
    'cfgSetTagCutWithContent' => [
        'type' => 'textarea',
        'value' => 'script,object,iframe,style',
    ],
    'cfgSetTagNoAutoBr' => [
        'type' => 'textarea',
        'value' => 'ul,ol,object,table,thead,tbody,tfoot,colgroup,tr',
    ],
    'cfgSetTagParamDefault' => [
        'type' => 'textarea',
        'value' => '[["a","rel","noopener noreferrer",false]]',
    ],
    'cfgSetTagParamsRequired' => [
        'type' => 'textarea',
        'value' => '{"img":["src"],"a":["href"]}',
    ],

    'cfgSetTagNoTypography' => [
        'type' => 'textarea',
        'value' => 'pre,code,video',
    ],
    'cfgSetTagPreformatted' => [
        'type' => 'textarea',
        'value' => 'pre,code',
    ],
    'cfgSetTagBlockType' => [
        'type' => 'textarea',
        'value' => '["h4","h5","h6","ol","ul","blockquote","pre","code","video"]',
    ],
    'cfgSetTagShort' => [
        'type' => 'textarea',
        'value' => 'br,img,hr,cut,col',
    ],
    'cfgSetTagIsEmpty' => [
        'type' => 'textarea',
        'value' => 'colgroup',
    ],

    'cfgSetXHTMLMode' => [
        'type' => 'combo-boolean',
        'value' => false,
    ],
];

foreach ($tmp as $k => $v) {
    $properties[] = array_merge([
        'name' => $k,
        'desc' => PKG_NAME_LOWER . '_prop_' . $k,
        'lexicon' => PKG_NAME_LOWER . ':properties',
    ], $v);
}

return $properties;