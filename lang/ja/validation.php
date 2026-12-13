<?php

/*
 * Japanese messages for the validation rules this application uses. A rule that is not listed here falls back to
 * the English message (APP_FALLBACK_LOCALE).
 */
return [
    'between' => [
        'numeric' => ':attributeは:minから:maxまでの数にしてください。',
        'string' => ':attributeは:min文字から:max文字にしてください。',
    ],
    'confirmed' => ':attributeが確認用と一致しません。',
    'date' => ':attributeは正しい日付にしてください。',
    'after_or_equal' => ':attributeは:date以降の日付にしてください。',
    'date_format' => ':attributeは:formatの形式で入力してください。',
    'email' => ':attributeは正しいメールアドレスの形式で入力してください。',
    'enum' => '選択された:attributeは正しくありません。',
    'exists' => '選択された:attributeは正しくありません。',
    'in' => '選択された:attributeは正しくありません。',
    'integer' => ':attributeは整数にしてください。',
    'lowercase' => ':attributeは小文字で入力してください。',
    'max' => [
        'numeric' => ':attributeは:max以下にしてください。',
        'string' => ':attributeは:max文字以内にしてください。',
    ],
    'min' => [
        'numeric' => ':attributeは:min以上にしてください。',
        'string' => ':attributeは:min文字以上にしてください。',
    ],
    'password' => [
        'letters' => ':attributeには英字を1文字以上含めてください。',
        'mixed' => ':attributeには大文字と小文字をそれぞれ1文字以上含めてください。',
        'numbers' => ':attributeには数字を1文字以上含めてください。',
        'symbols' => ':attributeには記号を1文字以上含めてください。',
        'uncompromised' => 'この:attributeは過去に漏えいしたことがあります。別の:attributeにしてください。',
    ],
    'regex' => ':attributeの形式が正しくありません。',
    'required' => ':attributeを入力してください。',
    'required_if' => ':otherが:valueの場合、:attributeを入力してください。',
    'string' => ':attributeは文字列にしてください。',
    'unique' => 'この:attributeはすでに使われています。',

    'attributes' => [
        'name' => '名前',
        'email' => 'メールアドレス',
        'password' => 'パスワード',
        'password_confirmation' => 'パスワード（確認）',
        'role' => '役割',
        'move_in_date' => '入居日',
        'move_out_date' => '退去日',
        'rotation_starts_on' => '当番に入る最初の週',
        'month' => '月',
        'portal' => 'ログイン画面の種類',
        'token' => '再設定のリンク',
        'link_token' => '連携トークン',
        'date' => '日付',
        'reason' => '理由',
        'week' => '週',
        'limit' => '件数',
    ],
];
