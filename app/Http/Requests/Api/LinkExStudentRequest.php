<?php

namespace App\Http\Requests\Api;

use App\Models\ExStudent;
use App\Models\User;
use App\UserRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class LinkExStudentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The member is named by the member ID admins see (e.g. "G-2005-0001").
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'member_id' => ['required', 'string', 'max:50'],
        ];
    }

    /**
     * The member must exist and must not already be linked to another ex-student.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $member = $this->member();
                if (! $member) {
                    $validator->errors()->add('member_id', 'No member has this member ID.');

                    return;
                }

                /** @var ExStudent $exStudent */
                $exStudent = $this->route('exStudent');
                $taken = ExStudent::query()
                    ->where('user_id', $member->id)
                    ->whereKeyNot($exStudent->id)
                    ->exists();
                if ($taken) {
                    $validator->errors()->add('member_id', 'This member is already linked to another ex-student.');
                }
            },
        ];
    }

    /**
     * The member named by the request, matched without regard to case or surrounding spaces.
     */
    public function member(): ?User
    {
        return User::query()
            ->where('role', UserRole::Member)
            ->whereRaw('UPPER(member_id) = ?', [mb_strtoupper(trim((string) $this->input('member_id')))])
            ->first();
    }
}
