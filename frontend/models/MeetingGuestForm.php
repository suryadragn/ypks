<?php

namespace frontend\models;

use yii\base\Model;

/**
 * Form tamu sebelum masuk rapat online.
 * Email dipakai sebagai identitas tetap supaya satu orang dihitung sekali per bulan (kuota JaaS).
 */
class MeetingGuestForm extends Model
{
    public $name;
    public $email;

    public function rules()
    {
        return [
            [['name', 'email'], 'required'],
            [['name', 'email'], 'trim'],
            ['name', 'string', 'min' => 2, 'max' => 100],
            ['email', 'email'],
            ['email', 'string', 'max' => 150],
        ];
    }

    public function attributeLabels()
    {
        return [
            'name' => 'Nama lengkap',
            'email' => 'Email',
        ];
    }
}
