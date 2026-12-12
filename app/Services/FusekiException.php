<?php

namespace App\Services;

/**
 * Kegagalan transport, status, maupun bentuk balasan saat berbicara dengan Fuseki.
 *
 * Klien selalu mengubah kegagalan menjadi exception ini supaya pemanggil
 * (mis. perintah `museum:upload`) cukup menangkap satu tipe saja dan tidak
 * pernah berakhir dengan stack trace.
 */
class FusekiException extends \RuntimeException {}
