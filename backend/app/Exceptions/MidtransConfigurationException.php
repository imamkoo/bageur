<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Konfigurasi Midtrans (server/client key) belum lengkap. Dipisah dari
 * PaymentAttemptBlockedException supaya controller bisa memberikan pesan yang
 * berbeda (dan tidak membingungkan pengguna) dibanding kegagalan koneksi nyata.
 */
final class MidtransConfigurationException extends RuntimeException {}
