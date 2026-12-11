<?php

declare(strict_types=1);

/*
| Arabic validation messages for the rules the DocType engine and the auth
| screens use. Add more as new rules appear.
*/

return [
    'array' => 'حقل :attribute لازم يكون قائمة.',
    'between' => [
        'numeric' => 'حقل :attribute لازم يكون بين :min و :max.',
        'string' => 'حقل :attribute لازم يكون بين :min و :max حرف.',
    ],
    'boolean' => 'حقل :attribute لازم يكون نعم أو لا.',
    'date' => 'حقل :attribute لازم يكون تاريخ صحيح.',
    'date_format' => 'حقل :attribute لازم يكون بالصيغة :format.',
    'decimal' => 'حقل :attribute لازم يكون فيه :decimal رقم عشري.',
    'email' => 'حقل :attribute لازم يكون إيميل صحيح.',
    'exists' => 'القيمة المختارة في :attribute مش موجودة.',
    'in' => 'القيمة المختارة في :attribute مش من الاختيارات المتاحة.',
    'integer' => 'حقل :attribute لازم يكون رقم صحيح.',
    'max' => [
        'numeric' => 'حقل :attribute ما يزيدش عن :max.',
        'string' => 'حقل :attribute ما يزيدش عن :max حرف.',
        'array' => 'حقل :attribute ما يزيدش عن :max عنصر.',
    ],
    'min' => [
        'numeric' => 'حقل :attribute ما يقلش عن :min.',
        'string' => 'حقل :attribute ما يقلش عن :min حرف.',
    ],
    'numeric' => 'حقل :attribute لازم يكون رقم.',
    'regex' => 'صيغة :attribute مش صحيحة.',
    'required' => 'حقل :attribute مطلوب.',
    'string' => 'حقل :attribute لازم يكون نص.',
    'unique' => 'قيمة :attribute مستخدمة قبل كده.',

    'attributes' => [
        'email' => 'الإيميل',
        'password' => 'كلمة المرور',
    ],
];
