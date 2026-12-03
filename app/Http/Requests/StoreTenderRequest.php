<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreTenderRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'division_id' => 'nullable|integer|exists:divisions,id',
            'title' => 'required|string|max:255|regex:/^(?![\s\S]*<\s*\/?\s*[a-z][^>]*>)(?![\s\S]*\bon\w+\s*=)(?![\s\S]*javascript\s*:)[\p{L}\p{N}\p{M}\p{Zs}\p{P}\p{S}]*$/iu',
            'title_hi' => 'required|string|max:255|regex:/^(?![\s\S]*<\s*\/?\s*[a-z][^>]*>)(?![\s\S]*\bon\w+\s*=)(?![\s\S]*javascript\s*:)[\p{L}\p{N}\p{M}\p{Zs}\p{P}\p{S}]*$/iu',
            'issuing_authority' => 'nullable|string|max:255|regex:/^(?![\s\S]*<\s*\/?\s*[a-z][^>]*>)(?![\s\S]*\bon\w+\s*=)(?![\s\S]*javascript\s*:)[\p{L}\p{N}\p{M}\p{Zs}\p{P}\p{S}]*$/iu',
            'issuing_authority_hi' => 'nullable|string|max:255|regex:/^(?![\s\S]*<\s*\/?\s*[a-z][^>]*>)(?![\s\S]*\bon\w+\s*=)(?![\s\S]*javascript\s*:)[\p{L}\p{N}\p{M}\p{Zs}\p{P}\p{S}]*$/iu',
            'publish_date' => 'required|date',
            'start_date' => 'required|date|before_or_equal:end_date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'file_name' => 'required|file|mimes:pdf|max:51200',
            'file_name_hi' => 'nullable|file|mimes:pdf|max:51200',
        ];
    }

    public function messages(): array
{
    return [
        'division_id.integer' => 'Please select a valid Division.',
        'division_id.exists' => 'Please select a valid Division.',

        'title.required' => 'Please enter the Title.',
        'title.max' => 'The Title must not exceed 255 characters.',
        'title.regex' => 'Please enter a valid Title.',

        'title_hi.required' => 'Please enter the Hindi Title.',
        'title_hi.max' => 'The Hindi Title must not exceed 255 characters.',
        'title_hi.regex' => 'Please enter a valid Hindi Title.',

        'issuing_authority.max' => 'The Issuing Authority must not exceed 255 characters.',
        'issuing_authority.regex' => 'Please enter a valid Issuing Authority.',

        'issuing_authority_hi.max' => 'The Hindi Issuing Authority must not exceed 255 characters.',
        'issuing_authority_hi.regex' => 'Please enter a valid Hindi Issuing Authority.',

        'publish_date.required' => 'Please select the Publish Date.',
        'publish_date.date' => 'Please enter a valid Publish Date.',

        'start_date.required' => 'Please select the Start Date.',
        'start_date.date' => 'Please enter a valid Start Date.',
        'start_date.before_or_equal' => 'The Start Date must be the same as or earlier than the End Date.',

        'end_date.date' => 'Please enter a valid End Date.',
        'end_date.after_or_equal' => 'The End Date must be the same as or later than the Start Date.',

        'file_name.required' => 'Please upload the PDF file.',
        'file_name.file' => 'Please select a valid PDF file.',
        'file_name.mimes' => 'Only PDF files are allowed.',
        'file_name.max' => 'The PDF file size must not exceed 50 MB.',

        'file_name_hi.file' => 'Please select a valid Hindi PDF file.',
        'file_name_hi.mimes' => 'Only PDF files are allowed for the Hindi document.',
        'file_name_hi.max' => 'The Hindi PDF file size must not exceed 50 MB.',
    ];
}

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json([
                'success' => false,
                'message' => 'Validation errors',
                'errors' => $validator->errors(),
            ], 422)
        );
    }
}
