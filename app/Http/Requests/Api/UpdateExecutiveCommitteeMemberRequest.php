<?php

namespace App\Http\Requests\Api;

use App\Models\ExecutiveCommitteeMember;
use App\Models\MemberType;
use App\UserRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateExecutiveCommitteeMemberRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')->where('role', UserRole::Member->value)],
            'member_type_id' => ['sometimes', 'required', 'integer', 'exists:member_types,id'],
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'profession' => ['sometimes', 'nullable', 'string', 'max:255'],
            'institute' => ['sometimes', 'nullable', 'string', 'max:255'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'signature' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            'remove_photo' => ['sometimes', 'boolean'],
            'remove_signature' => ['sometimes', 'boolean'],
            'served_from' => ['sometimes', 'required', 'date'],
            'served_to' => ['sometimes', 'required', 'date'],
            'show_in_archive' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * After the update the entry must still have a name, dates inside its term, and a signature only on a
     * signing post.
     *
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                /** @var ExecutiveCommitteeMember $entry */
                $entry = $this->route('executiveCommitteeMember');

                $userId = $this->has('user_id') ? $this->input('user_id') : $entry->user_id;
                $name = $this->has('name') ? $this->input('name') : $entry->name;
                if (blank($userId) && blank($name)) {
                    $validator->errors()->add('name', 'A name is required when no member account is linked.');
                }

                $from = $this->filled('served_from') ? date('Y-m-d', strtotime($this->input('served_from'))) : $entry->served_from->toDateString();
                $to = $this->filled('served_to') ? date('Y-m-d', strtotime($this->input('served_to'))) : $entry->served_to->toDateString();
                StoreExecutiveCommitteeMemberRequest::validateServedDates($validator, $entry->term, $from, $to);

                $post = $this->filled('member_type_id') ? MemberType::findOrFail($this->integer('member_type_id')) : $entry->memberType;
                if ($this->hasFile('signature') && ! $post->isSignatoryPost()) {
                    $validator->errors()->add('signature', StoreExecutiveCommitteeMemberRequest::SIGNATURE_POST_MESSAGE);
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'signature.image' => 'The signature must be a JPG or PNG image.',
            'signature.mimes' => 'The signature must be a JPG or PNG image.',
        ];
    }
}
