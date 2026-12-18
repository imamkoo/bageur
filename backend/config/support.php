<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Kanal Pengaduan Bantuan
    |--------------------------------------------------------------------------
    |
    | Alamat email tujuan setiap pengaduan yang masuk dari form bantuan
    | publik (/support). Dapat diganti lewat environment SUPPORT_EMAIL.
    |
    */

    'complaint_recipient' => env('SUPPORT_EMAIL', 'support@followtheline.id'),

];
