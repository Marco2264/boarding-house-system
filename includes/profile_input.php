<?php
require_once __DIR__.'/boarder_catalogs.php';
function profileInput(array $source, bool $requireContact=false, bool $requireBirthday=true, int $contactMaxLength=30): array {
    $v = [];
    foreach (['first_name','middle_initial','last_name','birthday','province_code','city_code','barangay_code','address_line','boarder_type','occupation_uri','contact_number','email','parents_name'] as $key) $v[$key] = textValue($source, $key);
    checkedText($v['first_name'],70,'First name');
    checkedText($v['last_name'],70,'Last name');
    $v['middle_initial'] = rtrim($v['middle_initial'], '.');
    if ($v['middle_initial']!=='' && !preg_match('/^\p{L}$/u',$v['middle_initial'])) throw new RuntimeException('Middle initial must be one letter.');
    $v['full_name'] = $v['first_name'].($v['middle_initial']!=='' ? ' '.$v['middle_initial'].'.' : '').' '.$v['last_name'];
    if (($requireBirthday || $v['birthday'] !== '') &&
        (!validDate($v['birthday']) || $v['birthday'] > date('Y-m-d') || boarderAge($v['birthday']) > 120)) {
        throw new RuntimeException('Enter a valid birthday within the last 120 years.');
    }
    checkedText($v['contact_number'],$contactMaxLength,'Contact number',$requireContact);
    if ($v['contact_number']!=='' && !preg_match('/^(?:09[0-9]{9}|\+639[0-9]{9})$/D',str_replace([' ','-'],'',$v['contact_number']))) throw new RuntimeException('Enter a Philippine mobile number: 09123456789 or +639123456789.');
    checkedText($v['email'],150,'Email',false);
    if ($v['email']!=='' && !filter_var($v['email'],FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter a valid email address.');
    $parents = [];
    foreach (['father','mother'] as $parent) {
        $contact = $parent.'_contact_number';
        $v[$contact] = textValue($source,$contact);
        checkedText($v[$contact],$contactMaxLength,ucfirst($parent).' contact number',false);
        if ($v[$contact]!=='' && !preg_match('/^(?:09[0-9]{9}|\+639[0-9]{9})$/D',str_replace([' ','-'],'',$v[$contact]))) throw new RuntimeException('Enter a valid '. $parent .' mobile number: 09123456789 or +639123456789.');
        foreach (['first_name','middle_initial','last_name'] as $part) {
            $field = $parent.'_'.$part;
            $v[$field] = textValue($source,$field);
            if ($part==='middle_initial') {
                $v[$field] = rtrim($v[$field],'.');
                if ($v[$field]!=='' && !preg_match('/^\p{L}$/u',$v[$field])) throw new RuntimeException(ucfirst($parent).' middle initial must be one letter.');
            } else checkedText($v[$field],70,ucfirst($parent).' '.str_replace('_',' ',$part),false);
        }
        $name = implode(' ',array_filter([$v[$parent.'_first_name'],$v[$parent.'_middle_initial']!=='' ? $v[$parent.'_middle_initial'].'.' : '',$v[$parent.'_last_name']]));
        if ($name!=='') $parents[] = ucfirst($parent).': '.$name;
    }
    $v['parents_name'] = $parents ? implode('; ',$parents) : '';
    checkedText($v['address_line'],100,'House / street',false);
    $v['province_name'] = selectedAddress(addressChoices('provinces'),$v['province_code']);
    $v['city_name'] = selectedAddress(addressChoices('cities',$v['province_code']),$v['city_code']);
    $v['barangay_name'] = selectedAddress(addressChoices('barangays',$v['city_code']),$v['barangay_code']);
    $v['address'] = implode(', ',array_filter([$v['address_line'],$v['barangay_name'],$v['city_name'],$v['province_name']]));
    checkedText($v['address'],255,'Complete address');
    if (!in_array($v['boarder_type'],['student','working'],true)) throw new RuntimeException('Choose Student or Working.');
    $v['occupation'] = $v['boarder_type']==='working' ? checkedText(textValue($source,'occupation'),200,'Occupation') : '';
    $v['occupation_uri']='';
    return $v;
}
