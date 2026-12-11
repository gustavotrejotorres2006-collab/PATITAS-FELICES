<?php

namespace App\Http\Requests\Portal;

/**
 * Valida la confirmación de la fusión (irreversible) de una mascota duplicada.
 *
 * Usa las mismas reglas y mensajes que `FusionarPropietarioRequest`.
 */
class FusionarMascotaRequest extends FusionarPropietarioRequest {}
