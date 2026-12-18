<?php

return [
    /*
     * Umur maksimum kursi ditahan untuk pendaftaran yang belum dibayar.
     * Default 60 menit: setelah itu kursi dilepas agar tidak menahan kuota.
     *
     * Setelah jendela ini lewat, perintah `registrations:expire-unpaid` memeriksa
     * status order ke Midtrans; kursi hanya dilepas bila gateway memastikan order
     * tidak mungkin dibayar lagi (expire/cancel/tidak ada). Nilai ini juga
     * menjadi batas atas umur sesi Snap, sehingga tidak ada order yang masih
     * bisa dibayar setelah kursinya dilepas.
     */
    'unpaid_expiry_minutes' => (int) env('REGISTRATION_UNPAID_EXPIRY_MINUTES', 60),

    /** Jumlah registrasi yang diperiksa per putaran di background command. */
    'unpaid_expiry_chunk' => (int) env('REGISTRATION_UNPAID_EXPIRY_CHUNK', 50),
];
