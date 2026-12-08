<?php
require_once __DIR__.'/profile_input.php';
function profileSection(array $source, string $section, array $before): array {
    $get = fn($key) => textValue($source,$key);
    if ($section === 'personal') {
        $v = ['first_name'=>$get('first_name'),'middle_initial'=>rtrim($get('middle_initial'),'.'),'last_name'=>$get('last_name'),'birthday'=>$get('birthday')];
        checkedText($v['first_name'],70,'First name'); checkedText($v['last_name'],70,'Last name');
        if ($v['middle_initial']!=='' && !preg_match('/^\p{L}$/u',$v['middle_initial'])) throw new RuntimeException('Middle initial must be one letter.');
        if (!validDate($v['birthday']) || $v['birthday']>date('Y-m-d') || boarderAge($v['birthday'])>120) throw new RuntimeException('Enter a valid birthday within the last 120 years.');
        $v['full_name']=$v['first_name'].($v['middle_initial']!=='' ? ' '.$v['middle_initial'].'.' : '').' '.$v['last_name'];
        $v['age']=boarderAge($v['birthday']);
        return $v;
    }
    if ($section === 'contact') {
        $v=['contact_number'=>$get('contact_number'),'email'=>$get('email')];
        checkedText($v['contact_number'],30,'Contact number',false); checkedText($v['email'],150,'Email',false);
        if ($v['contact_number']!=='' && !preg_match('/^[+0-9 ()-]{7,30}$/D',$v['contact_number'])) throw new RuntimeException('Enter a valid contact number.');
        if ($v['email']!=='' && !filter_var($v['email'],FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter a valid email address.');
        return $v;
    }
    if ($section === 'address') {
        $v=['province_code'=>$get('province_code'),'city_code'=>$get('city_code'),'barangay_code'=>$get('barangay_code'),'address_line'=>$get('address_line')];
        checkedText($v['address_line'],100,'House / street',false);
        $v['province_name']=selectedAddress(addressChoices('provinces'),$v['province_code']);
        $v['city_name']=selectedAddress(addressChoices('cities',$v['province_code']),$v['city_code']);
        $v['barangay_name']=selectedAddress(addressChoices('barangays',$v['city_code']),$v['barangay_code']);
        $v['permanent_address']=implode(', ',array_filter([$v['address_line'],$v['barangay_name'],$v['city_name'],$v['province_name']]));
        checkedText($v['permanent_address'],255,'Complete address');
        return $v;
    }
    if ($section === 'occupation') {
        $v=['boarder_type'=>$get('boarder_type'),'occupation_uri'=>$get('occupation_uri')];
        if (!in_array($v['boarder_type'],['student','working'],true)) throw new RuntimeException('Choose Student or Working.');
        $v['occupation']=$v['boarder_type']==='working' ? occupationName($v['occupation_uri']) : '';
        if ($v['boarder_type']==='student') $v['occupation_uri']='';
        checkedText($v['occupation'],200,'Occupation',false);
        return $v;
    }
    if ($section === 'parents') {
        $v=[]; $names=[];
        foreach (['father','mother'] as $parent) {
            foreach (['first_name','middle_initial','last_name','contact_number'] as $part) {
                $key=$parent.'_'.$part; $v[$key]=$get($key);
                if ($part==='middle_initial') {
                    $v[$key]=rtrim($v[$key],'.');
                    if ($v[$key]!=='' && !preg_match('/^\p{L}$/u',$v[$key])) throw new RuntimeException(ucfirst($parent).' middle initial must be one letter.');
                } else {
                    checkedText($v[$key],$part==='contact_number' ? 30 : 70,ucfirst($parent).' '.str_replace('_',' ',$part),false);
                    if ($part==='contact_number' && $v[$key]!=='' && !preg_match('/^[+0-9 ()-]{7,30}$/D',$v[$key])) throw new RuntimeException('Enter a valid '.$parent.' contact number.');
                }
            }
            $name=implode(' ',array_filter([$v[$parent.'_first_name'],$v[$parent.'_middle_initial']!=='' ? $v[$parent.'_middle_initial'].'.' : '',$v[$parent.'_last_name']]));
            if ($name!=='') $names[]=ucfirst($parent).': '.$name;
        }
        $v['parents_name']=implode('; ',$names);
        return $v;
    }
    throw new RuntimeException('Choose a profile category.');
}
