<?php

namespace frontend\models;

use yii\base\Model;

/**
 * Form tamu sebelum masuk rapat online: cukup nama (JaaS maupun Google Meet).
 * Kuota JaaS dihitung per browser, jadi email tidak diperlukan.
 */
class MeetingGuestForm extends Model
{
    public $name;

    public function rules()
    {
        return [
            ['name', 'trim'],
            ['name', 'required'],
            ['name', 'string', 'min' => 2, 'max' => 100],
        ];
    }

    public function attributeLabels()
    {
        return [
            'name' => 'Nama lengkap',
        ];
    }
}
