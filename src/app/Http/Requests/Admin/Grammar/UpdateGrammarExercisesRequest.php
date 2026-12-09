<?php

namespace App\Http\Requests\Admin\Grammar;

use App\Services\GrammarPractice;
use App\Services\Learning\AnswerNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateGrammarExercisesRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'revision' => 'required|integer|min:0',
            'rules' => 'present|array|list',
            'rules.*' => 'required|array:instruction,explanation,hint,choices,mode,examples',
            'rules.*.instruction' => 'required|string',
            'rules.*.explanation' => 'required|string',
            'rules.*.hint' => 'sometimes|required|string',
            'rules.*.mode' => ['sometimes', Rule::in(['listen'])],
            'rules.*.choices' => 'sometimes|array|list|min:2',
            'rules.*.choices.*' => 'required|string',
            'rules.*.examples' => 'required|array|list|min:1',
            'rules.*.examples.*' => 'required|array:prompt,answer,also,lineup,pieces,recording',
            'rules.*.examples.*.prompt' => 'required|string',
            'rules.*.examples.*.answer' => 'required|string',
            'rules.*.examples.*.also' => 'sometimes|array|list|min:1',
            'rules.*.examples.*.also.*' => 'required|string',
            'rules.*.examples.*.lineup' => 'sometimes|array|list|min:1',
            'rules.*.examples.*.lineup.*' => 'required|string',
            'rules.*.examples.*.pieces' => 'sometimes|array|list|min:2',
            'rules.*.examples.*.pieces.*' => 'required|string',
            'rules.*.examples.*.recording' => ['sometimes', 'string', Rule::in(GrammarPractice::recordings())],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            foreach ($this->input('rules') as $index => $rule) {
                $path = "rules.$index";
                $choices = array_map([AnswerNormalizer::class, 'normalize'], $rule['choices'] ?? []);
                $listening = isset($rule['mode']);
                if ($choices && ($listening || in_array('', $choices, true) || count(array_unique($choices)) !== count($choices))) {
                    $validator->errors()->add("$path.choices", 'Укажите разные варианты для задания с выбором ответа.');
                }
                foreach ($rule['examples'] as $number => $example) {
                    $key = "$path.examples.$number";
                    $answer = AnswerNormalizer::normalize($example['answer']);
                    if ($answer === '' || ($choices && !in_array($answer, $choices, true))) {
                        $validator->errors()->add("$key.answer", $choices ? 'Ответ должен совпадать с одним из вариантов.' : 'Введите ответ, который сможет проверить тренажёр.');
                    }
                    if ($listening && !preg_match('/^(0|[1-9][0-9]{0,9})$/D', $example['answer'])) {
                        $validator->errors()->add("$key.answer", 'Для аудирования введите число цифрами без ведущих нулей.');
                    }
                    if (isset($example['pieces']) && ($choices || $listening || implode(' ', $example['pieces']) !== $example['answer'])) {
                        $validator->errors()->add("$key.pieces", 'Части должны составлять правильный ответ в задании на сборку фразы.');
                    }
                    if (isset($example['recording']) && !$listening) {
                        $validator->errors()->add("$key.recording", 'Запись используется в задании на аудирование.');
                    }
                    if (isset($example['also']) && ($choices || isset($example['pieces']))) {
                        $validator->errors()->add("$key.also", 'Дополнительные ответы применяются к заданиям с вводом ответа.');
                    }
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'required' => 'Заполните поле.',
            'rules.*.examples.required' => 'Добавьте хотя бы один пример.',
            'rules.*.choices.min' => 'Укажите как минимум два варианта.',
            'rules.*.examples.*.pieces.min' => 'Укажите как минимум две части фразы.',
            'rules.*.examples.*.recording.in' => 'Выберите доступную аудиозапись.',
        ];
    }
}
