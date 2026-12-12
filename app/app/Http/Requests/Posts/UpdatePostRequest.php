<?php

namespace App\Http\Requests\Posts;

use App\Models\Post;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePostRequest extends FormRequest
{
    public function authorize(): bool
    {
        $post = $this->route('post');

        return $post instanceof Post && UpdatePostRules::editable($post, $this->user());
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return UpdatePostRules::rules($this->subject(), $this->all());
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return UpdatePostRules::messages($this->subject()?->account?->social);
    }

    /** @return array<callable> */
    public function after(): array
    {
        return [UpdatePostRules::after($this->subject(), $this->all())];
    }

    /**
     * Read from the route rather than the body: the account is fixed once a
     * post exists, so an update cannot change the platform it is judged
     * against.
     */
    private function subject(): ?Post
    {
        $post = $this->route('post');

        return $post instanceof Post ? $post : null;
    }
}
