<?php

namespace App\Exceptions\Admin;

use DomainException;

/**
 * Indica que una modificación de cuenta incumple una regla administrativa.
 * La respuesta HTTP se define en el manejador de excepciones, no en el servicio.
 */
class AccountChangeNotAllowed extends DomainException {}
