<?php
function systemFontPairs(): array {
    return [
        'warm'=>['label'=>'Fraunces + Plus Jakarta Sans','heading'=>"'Fraunces',Georgia,serif",'body'=>"'Plus Jakarta Sans',system-ui,sans-serif"],
        'boutique'=>['label'=>'DM Serif Display + Nunito','heading'=>"'DM Serif Display',Georgia,serif",'body'=>"'Nunito',system-ui,sans-serif"],
        'clean'=>['label'=>'Plus Jakarta Sans','heading'=>"'Plus Jakarta Sans',system-ui,sans-serif",'body'=>"'Plus Jakarta Sans',system-ui,sans-serif"],
        'cabin_open'=>['label'=>'Cabin + Open Sans','heading'=>"'Cabin',system-ui,sans-serif",'body'=>"'Open Sans',system-ui,sans-serif"],
        'lora_open'=>['label'=>'Lora + Open Sans','heading'=>"'Lora',Georgia,serif",'body'=>"'Open Sans',system-ui,sans-serif"],
        'montserrat_open'=>['label'=>'Montserrat + Open Sans','heading'=>"'Montserrat',system-ui,sans-serif",'body'=>"'Open Sans',system-ui,sans-serif"],
        'lora_jakarta'=>['label'=>'Lora + Plus Jakarta Sans','heading'=>"'Lora',Georgia,serif",'body'=>"'Plus Jakarta Sans',system-ui,sans-serif"],
        'fraunces_nunito'=>['label'=>'Fraunces + Nunito','heading'=>"'Fraunces',Georgia,serif",'body'=>"'Nunito',system-ui,sans-serif"],
        'dm_open'=>['label'=>'DM Serif Display + Open Sans','heading'=>"'DM Serif Display',Georgia,serif",'body'=>"'Open Sans',system-ui,sans-serif"],
        'cabin_nunito'=>['label'=>'Cabin + Nunito','heading'=>"'Cabin',system-ui,sans-serif",'body'=>"'Nunito',system-ui,sans-serif"],
        'montserrat_nunito'=>['label'=>'Montserrat + Nunito','heading'=>"'Montserrat',system-ui,sans-serif",'body'=>"'Nunito',system-ui,sans-serif"],
        'lora_nunito'=>['label'=>'Lora + Nunito','heading'=>"'Lora',Georgia,serif",'body'=>"'Nunito',system-ui,sans-serif"],
        'cabin'=>['label'=>'Cabin','heading'=>"'Cabin',system-ui,sans-serif",'body'=>"'Cabin',system-ui,sans-serif"],
        'nunito'=>['label'=>'Nunito','heading'=>"'Nunito',system-ui,sans-serif",'body'=>"'Nunito',system-ui,sans-serif"]
    ];
}
function systemColorSchemes(): array {
    return [
        'earth'=>['label'=>'Warm Earth','background'=>'#FBF9F4','surface'=>'#FFFDFB','text'=>'#2C2520','accent'=>'#D97457'],
        'blue'=>['label'=>'Classic Blue','background'=>'#F3F5F9','surface'=>'#FFFFFF','text'=>'#172337','accent'=>'#2563EB'],
        'creative'=>['label'=>'Creative Tangerine','background'=>'#F3F4F6','surface'=>'#FFFFFF','text'=>'#111827','accent'=>'#FF6B00'],
        'moss'=>['label'=>'Garden Moss','background'=>'#F7F8F2','surface'=>'#FFFFFB','text'=>'#303B2A','accent'=>'#53684A'],
        'ocean'=>['label'=>'Ocean Teal','background'=>'#F0F7F7','surface'=>'#FFFFFF','text'=>'#163D43','accent'=>'#087F8C'],
        'sage'=>['label'=>'Soft Sage','background'=>'#F3F6F0','surface'=>'#FDFFFA','text'=>'#283C30','accent'=>'#587D62'],
        'lavender'=>['label'=>'Lavender Studio','background'=>'#F6F3FA','surface'=>'#FFFFFF','text'=>'#352847','accent'=>'#8055AD'],
        'rose'=>['label'=>'Dusty Rose','background'=>'#FCF4F5','surface'=>'#FFFCFD','text'=>'#472A35','accent'=>'#B54B70'],
        'navy'=>['label'=>'Navy Office','background'=>'#F1F4F8','surface'=>'#FFFFFF','text'=>'#1B2D49','accent'=>'#244D86'],
        'amber'=>['label'=>'Honey Amber','background'=>'#FCF8ED','surface'=>'#FFFDF7','text'=>'#46351D','accent'=>'#D99B22'],
        'coffee'=>['label'=>'Coffee House','background'=>'#F5F0EA','surface'=>'#FFFCF8','text'=>'#3D2B24','accent'=>'#986445'],
        'coral'=>['label'=>'Coastal Coral','background'=>'#FFF5F0','surface'=>'#FFFCFA','text'=>'#442D29','accent'=>'#DC6853'],
        'plum'=>['label'=>'Plum Boutique','background'=>'#F7F2F7','surface'=>'#FFFCFF','text'=>'#402741','accent'=>'#924E89'],
        'forest'=>['label'=>'Deep Forest','background'=>'#EEF4F0','surface'=>'#FAFFFC','text'=>'#193B30','accent'=>'#257052'],
        'slate'=>['label'=>'Slate Minimal','background'=>'#F3F4F6','surface'=>'#FFFFFF','text'=>'#273341','accent'=>'#52677D'],
        'white'=>['label'=>'White Canvas','background'=>'#FFFFFF','surface'=>'#FFFFFF','text'=>'#252525','accent'=>'#3C65D8']
    ];
}
function colorLuminance(string $hex): float {
    $rgb=array_map(static function($value){$v=hexdec($value)/255;return $v<=.04045 ? $v/12.92 : (($v+.055)/1.055)**2.4;},str_split(substr($hex,1),2));
    return $rgb[0]*.2126+$rgb[1]*.7152+$rgb[2]*.0722;
}
function colorContrast(string $a,string $b): float {$x=colorLuminance($a);$y=colorLuminance($b);return (max($x,$y)+.05)/(min($x,$y)+.05);}
function mixThemeColors(string $a,string $b,float $weight): string {
    $result='#';for($i=1;$i<7;$i+=2)$result.=str_pad(dechex((int)round(hexdec(substr($a,$i,2))*$weight+hexdec(substr($b,$i,2))*(1-$weight))),2,'0',STR_PAD_LEFT);return $result;
}
function checkedThemeColor(string $value): string {
    if(!preg_match('/^#[a-fA-F0-9]{6}$/D',$value))throw new RuntimeException('Choose a valid six-digit color.');
    return strtoupper($value);
}
function appearanceInput(array $input,array $before): array {
    $values=[];
    foreach(['location_address'=>255,'location_city'=>100] as $field=>$limit)$values[$field]=checkedText(array_key_exists($field,$input)?textValue($input,$field):($before[$field] ?? ''),$limit,$field==='location_address'?'Location address':'City');
    $map=array_key_exists('location_map_url',$input)?textValue($input,'location_map_url'):($before['location_map_url'] ?? '');
    if($map!=='') {
        $url=parse_url($map);$host=strtolower($url['host'] ?? '');
        if(strlen($map)>1000 || ($url['scheme'] ?? '')!=='https' || isset($url['user']) || isset($url['pass']) || !in_array($host,['www.google.com','google.com','maps.google.com','maps.app.goo.gl','goo.gl'],true))throw new RuntimeException('Use a valid HTTPS Google Maps link.');
    }
    $values['location_map_url']=$map;
    $lat=array_key_exists('location_lat',$input)?textValue($input,'location_lat'):($before['location_lat'] ?? '');
    $lng=array_key_exists('location_lng',$input)?textValue($input,'location_lng'):($before['location_lng'] ?? '');
    if(($lat==='' || $lat===null) && ($lng==='' || $lng===null)) {$values['location_lat']=null;$values['location_lng']=null;}
    else {
        foreach(['location_lat'=>[$lat,90],'location_lng'=>[$lng,180]] as $field=>[$coordinate,$limit]) {
            if(!is_string($coordinate) || !preg_match('/^-?\d{1,3}(?:\.\d{1,7})?$/D',$coordinate) || abs((float)$coordinate)>$limit)throw new RuntimeException('Select a valid location on the map.');
            $values[$field]=number_format((float)$coordinate,7,'.','');
        }
    }
    if(array_key_exists('location_lat',$input) || array_key_exists('location_lng',$input)) {
        $values['location_map_url']=$values['location_lat']===null ? '' : 'https://www.google.com/maps?q='.$values['location_lat'].','.$values['location_lng'];
    }
    $values['font_pair']=textValue($input,'font_pair') ?: ($before['font_pair'] ?? 'warm');
    $values['color_scheme']=textValue($input,'color_scheme') ?: ($before['color_scheme'] ?? 'earth');
    if(!isset(systemFontPairs()[$values['font_pair']]))throw new RuntimeException('Choose one of the available font pairings.');
    if(!isset(systemColorSchemes()[$values['color_scheme']]) && $values['color_scheme']!=='custom')throw new RuntimeException('Choose an available color scheme.');
    $palette=systemColorSchemes()[$values['color_scheme']] ?? null;
    foreach(['background','surface','text','accent'] as $key) {
        $field='theme_'.$key;
        $values[$field]=checkedThemeColor(array_key_exists($field,$input)?textValue($input,$field):($palette[$key] ?? $before[$field] ?? systemColorSchemes()['earth'][$key]));
        if($palette && array_key_exists($field,$input) && $values[$field]!==strtoupper($palette[$key]))$values['color_scheme']='custom';
    }
    if(colorContrast($values['theme_text'],$values['theme_background'])<4.5 || colorContrast($values['theme_text'],$values['theme_surface'])<4.5)throw new RuntimeException('Choose text and background colors with stronger contrast so the system stays readable.');
    return $values;
}
function systemLocation(): string {global $pdo;return systemSettings($pdo)['location_address'] ?? 'BCC, Baliwasan, Zamboanga City';}
function systemCity(): string {global $pdo;return systemSettings($pdo)['location_city'] ?? 'Zamboanga';}
function systemMapUrl(): string {global $pdo;return systemSettings($pdo)['location_map_url'] ?? '';}
function systemAppearanceCss(?array $settings=null): string {
    global $pdo;$settings ??=systemSettings($pdo);$css=':root{';
    $colors = ['background'=>'#FFFFFF', 'surface'=>'#FFFFFF', 'text'=>'#172337', 'accent'=>'#000000'];
    foreach ($colors as $key=>$value) {
        $css.='--theme-'.$key.':'.$value.';';
    }
    $contrast=colorContrast('#FFFFFF',$colors['accent'])>=colorContrast('#000000',$colors['accent'])?'#FFFFFF':'#000000';
    $hover=mixThemeColors($colors['accent'],$colors['text'],.85);
    $hoverContrast=colorContrast('#FFFFFF',$hover)>=colorContrast('#000000',$hover) ? '#FFFFFF' : '#000000';
    $link=$colors['accent'];for($step=0;$step<=10;$step++) {$link=mixThemeColors($colors['text'],$colors['accent'],$step/10);if(colorContrast($link,$colors['background'])>=4.5 && colorContrast($link,$colors['surface'])>=4.5)break;}
    $font=systemFontPairs()[$settings['font_pair'] ?? 'warm'] ?? systemFontPairs()['warm'];
    $darkText=$colors['text'];
    for($step=0;$step<=10;$step++) {$darkText=mixThemeColors('#FFFFFF',$colors['text'],$step/10);if(colorContrast($darkText,'#303030')>=7)break;}
    return $css.'--theme-button-hover:'.$hover.';--theme-button-hover-text:'.$hoverContrast.';--theme-dark-text:'.$darkText.';--theme-link:'.$link.';--theme-button-text:'.$contrast.';--font-family:'.$font['body'].';--font-heading:'.$font['heading'].';}';
}
