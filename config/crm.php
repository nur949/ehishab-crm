<?php

return [

    /*
    | The 64 districts, English name => Bangla name. Used for the district
    | picker and to guess the district from a pasted address.
    */
    'districts' => [
        'Dhaka' => 'ঢাকা', 'Gazipur' => 'গাজীপুর', 'Narayanganj' => 'নারায়ণগঞ্জ', 'Narsingdi' => 'নরসিংদী', 'Munshiganj' => 'মুন্সীগঞ্জ',
        'Manikganj' => 'মানিকগঞ্জ', 'Tangail' => 'টাঙ্গাইল', 'Kishoreganj' => 'কিশোরগঞ্জ', 'Faridpur' => 'ফরিদপুর', 'Rajbari' => 'রাজবাড়ী',
        'Gopalganj' => 'গোপালগঞ্জ', 'Madaripur' => 'মাদারীপুর', 'Shariatpur' => 'শরীয়তপুর',
        'Chattogram' => 'চট্টগ্রাম', "Cox's Bazar" => 'কক্সবাজার', 'Cumilla' => 'কুমিল্লা', 'Feni' => 'ফেনী', 'Noakhali' => 'নোয়াখালী',
        'Lakshmipur' => 'লক্ষ্মীপুর', 'Chandpur' => 'চাঁদপুর', 'Brahmanbaria' => 'ব্রাহ্মণবাড়িয়া', 'Rangamati' => 'রাঙ্গামাটি',
        'Khagrachari' => 'খাগড়াছড়ি', 'Bandarban' => 'বান্দরবান',
        'Sylhet' => 'সিলেট', 'Moulvibazar' => 'মৌলভীবাজার', 'Habiganj' => 'হবিগঞ্জ', 'Sunamganj' => 'সুনামগঞ্জ',
        'Rajshahi' => 'রাজশাহী', 'Bogura' => 'বগুড়া', 'Naogaon' => 'নওগাঁ', 'Natore' => 'নাটোর', 'Pabna' => 'পাবনা',
        'Sirajganj' => 'সিরাজগঞ্জ', 'Chapainawabganj' => 'চাঁপাইনবাবগঞ্জ', 'Joypurhat' => 'জয়পুরহাট',
        'Rangpur' => 'রংপুর', 'Dinajpur' => 'দিনাজপুর', 'Thakurgaon' => 'ঠাকুরগাঁও', 'Panchagarh' => 'পঞ্চগড়', 'Nilphamari' => 'নীলফামারী',
        'Lalmonirhat' => 'লালমনিরহাট', 'Kurigram' => 'কুড়িগ্রাম', 'Gaibandha' => 'গাইবান্ধা',
        'Khulna' => 'খুলনা', 'Jashore' => 'যশোর', 'Satkhira' => 'সাতক্ষীরা', 'Bagerhat' => 'বাগেরহাট', 'Jhenaidah' => 'ঝিনাইদহ',
        'Magura' => 'মাগুরা', 'Narail' => 'নড়াইল', 'Kushtia' => 'কুষ্টিয়া', 'Chuadanga' => 'চুয়াডাঙ্গা', 'Meherpur' => 'মেহেরপুর',
        'Barishal' => 'বরিশাল', 'Bhola' => 'ভোলা', 'Patuakhali' => 'পটুয়াখালী', 'Pirojpur' => 'পিরোজপুর', 'Jhalokathi' => 'ঝালকাঠি', 'Barguna' => 'বরগুনা',
        'Mymensingh' => 'ময়মনসিংহ', 'Netrokona' => 'নেত্রকোনা', 'Jamalpur' => 'জামালপুর', 'Sherpur' => 'শেরপুর',
    ],

    /*
    | The districts by division, for the freelancer district picker.
    */
    'divisions' => [
        'Dhaka' => ['Dhaka', 'Gazipur', 'Narayanganj', 'Narsingdi', 'Munshiganj', 'Manikganj', 'Tangail', 'Kishoreganj', 'Faridpur', 'Rajbari', 'Gopalganj', 'Madaripur', 'Shariatpur'],
        'Chattogram' => ['Chattogram', "Cox's Bazar", 'Cumilla', 'Feni', 'Noakhali', 'Lakshmipur', 'Chandpur', 'Brahmanbaria', 'Rangamati', 'Khagrachari', 'Bandarban'],
        'Sylhet' => ['Sylhet', 'Moulvibazar', 'Habiganj', 'Sunamganj'],
        'Rajshahi' => ['Rajshahi', 'Bogura', 'Naogaon', 'Natore', 'Pabna', 'Sirajganj', 'Chapainawabganj', 'Joypurhat'],
        'Rangpur' => ['Rangpur', 'Dinajpur', 'Thakurgaon', 'Panchagarh', 'Nilphamari', 'Lalmonirhat', 'Kurigram', 'Gaibandha'],
        'Khulna' => ['Khulna', 'Jashore', 'Satkhira', 'Bagerhat', 'Jhenaidah', 'Magura', 'Narail', 'Kushtia', 'Chuadanga', 'Meherpur'],
        'Barishal' => ['Barishal', 'Bhola', 'Patuakhali', 'Pirojpur', 'Jhalokathi', 'Barguna'],
        'Mymensingh' => ['Mymensingh', 'Netrokona', 'Jamalpur', 'Sherpur'],
    ],

    /*
    | Old spellings and well known places, so an address like "Kamalganj,
    | Moulovibazar" or "Ashulia, Savar" still finds its district. "gonj" is
    | read as "ganj" before matching.
    */
    'district_aliases' => [
        'comilla' => 'Cumilla', 'chittagong' => 'Chattogram', 'chattagram' => 'Chattogram', 'ctg' => 'Chattogram',
        'jessore' => 'Jashore', 'barisal' => 'Barishal', 'bogra' => 'Bogura', 'moulovibazar' => 'Moulvibazar',
        'maulvibazar' => 'Moulvibazar', 'moulvi bazar' => 'Moulvibazar', 'chapai nawabganj' => 'Chapainawabganj',
        'cox bazar' => "Cox's Bazar", 'coxbazar' => "Cox's Bazar", 'coxsbazar' => "Cox's Bazar", 'jhalakati' => 'Jhalokathi',
        'jhalokati' => 'Jhalokathi', 'netrakona' => 'Netrokona', 'narshingdi' => 'Narsingdi', 'kishorganj' => 'Kishoreganj',
        'laxmipur' => 'Lakshmipur', 'khagrachhari' => 'Khagrachari', 'jaipurhat' => 'Joypurhat', 'potuakhali' => 'Patuakhali',
        'perojpur' => 'Pirojpur', 'sariatpur' => 'Shariatpur', 'moymonsingh' => 'Mymensingh', 'brahmmanbaria' => 'Brahmanbaria',
        'savar' => 'Dhaka', 'ashulia' => 'Dhaka', 'dhamrai' => 'Dhaka', 'keraniganj' => 'Dhaka', 'uttara' => 'Dhaka',
        'mirpur' => 'Dhaka', 'gulshan' => 'Dhaka', 'banani' => 'Dhaka', 'dhanmondi' => 'Dhaka', 'mohammadpur' => 'Dhaka',
        'motijheel' => 'Dhaka', 'jatrabari' => 'Dhaka', 'badda' => 'Dhaka', 'rampura' => 'Dhaka', 'bashundhara' => 'Dhaka',
        'khilgaon' => 'Dhaka', 'demra' => 'Dhaka', 'tongi' => 'Gazipur',
        // Bangla spellings people use besides the official ones.
        'বগুরা' => 'Bogura', 'গাজিপুর' => 'Gazipur', 'নারায়নগঞ্জ' => 'Narayanganj', 'মুন্সিগঞ্জ' => 'Munshiganj',
        'লক্ষীপুর' => 'Lakshmipur', 'টাংগাইল' => 'Tangail', 'রাঙামাটি' => 'Rangamati', 'কক্স বাজার' => "Cox's Bazar",
        'কক্সবাজার' => "Cox's Bazar", 'মৌলভী বাজার' => 'Moulvibazar', 'মৌলভীবাজার' => 'Moulvibazar',
        'চাঁপাই নবাবগঞ্জ' => 'Chapainawabganj', 'চাপাই নবাবগঞ্জ' => 'Chapainawabganj', 'চাঁপাই' => 'Chapainawabganj',
        'বি বাড়িয়া' => 'Brahmanbaria', 'ব্রাহ্মনবাড়িয়া' => 'Brahmanbaria', 'নোয়াখালি' => 'Noakhali', 'ঝালকাঠী' => 'Jhalokathi',
        'নেত্রকোণা' => 'Netrokona', 'চিটাগাং' => 'Chattogram', 'যশোহর' => 'Jashore', 'সাভার' => 'Dhaka', 'আশুলিয়া' => 'Dhaka',
        'মিরপুর' => 'Dhaka', 'উত্তরা' => 'Dhaka', 'কেরানীগঞ্জ' => 'Dhaka', 'টঙ্গী' => 'Gazipur',
    ],

    /*
    | Install planning defaults; Settings > Installs overrides both.
    | The full-time team covers the home districts. A far install with this
    | many devices or more goes to a full-time engineer first.
    */
    'home_districts' => ['Dhaka', 'Gazipur', 'Narayanganj', 'Narsingdi', 'Munshiganj', 'Manikganj'],
    'big_install_devices' => 5,

    /*
    | Items on a sale that need no setting up, so they do not count towards a
    | big install ("POS Roll, 8 pcs" counts as POS Roll).
    */
    'not_devices' => ['POS Roll', 'Barcode Sticker', 'Barcode Stand', 'Thermal Paper', 'Paper Roll'],

];
