<?php

namespace App\Http\Requests\Api;

/**
 * Updating an ex-student takes the same fields and rules as adding one. Linking is a separate request.
 */
class UpdateExStudentRequest extends StoreExStudentRequest {}
