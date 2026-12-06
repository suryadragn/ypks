<?php

namespace common\models;

use Yii;
use yii\base\NotSupportedException;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord;
use yii\web\IdentityInterface;

/**
 * User model
 *
 * @property int $id
 * @property string $username
 * @property string $password_hash
 * @property string $password_reset_token
 * @property string $verification_token
 * @property string $email
 * @property string $auth_key
 * @property int $status
 * @property int $created_at
 * @property int $updated_at
 * @property int $is_superadmin
 * @property string $password write-only password
 */
class User extends ActiveRecord implements IdentityInterface
{
    public const STATUS_DELETED = 0;
    public const STATUS_INACTIVE = 9;
    public const STATUS_ACTIVE = 10;

    /**
     * Properti virtual untuk menampung input dari form (array ID permission)
     */
    public $permission_ids = [];

    // Konstanta Kode Izin (untuk dicek di Controller)
    public const PERM_NEWS = 'news';
    public const PERM_GALLERY = 'gallery';
    public const PERM_INSTITUTION = 'institution';
    public const PERM_PAGE = 'page';
    public const PERM_MESSAGE = 'message';
    public const PERM_PROGRAM = 'program';
    public const PERM_MEETING = 'meeting';

    /**
     * Relasi ke tabel aggregate user_permissions
     */
    public function getMasterPermissions()
    {
        return $this->hasMany(MasterPermission::class, ['id' => 'permission_id'])
            ->viaTable('user_permissions', ['user_id' => 'id']);
    }

    /**
     * Daftar label izin yang diambil dari tabel referensi master_permissions
     */
    public static function getPermissionsList()
    {
        return \yii\helpers\ArrayHelper::map(
            MasterPermission::find()->asArray()->all(),
            'id', // Sekarang pakai ID sebagai key (Value untuk Checkbox)
            'name'
        );
    }

    /**
     * Cek apakah user punya akses ke modul tertentu (berdasarkan CODE-nya)
     */
    public function canAccess($permissionCode)
    {
        if ($this->is_superadmin) {
            return true;
        }

        // Cek apakah ada record di tabel aggregate dengan code yang dicari
        return $this->getMasterPermissions()
            ->where(['code' => $permissionCode])
            ->exists();
    }

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return '{{%user}}';
    }

    /**
     * {@inheritdoc}
     */
    public function behaviors()
    {
        return [
            TimestampBehavior::class,
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            ['status', 'default', 'value' => self::STATUS_INACTIVE],
            ['status', 'in', 'range' => [self::STATUS_ACTIVE, self::STATUS_INACTIVE, self::STATUS_DELETED]],
            [['permission_ids', 'is_superadmin'], 'safe'],
        ];
    }

    /**
     * Populate permission_ids after model is loaded from database
     */
    public function afterFind()
    {
        parent::afterFind();
        $this->permission_ids = \yii\helpers\ArrayHelper::getColumn($this->masterPermissions, 'id');
    }

    /**
     * Save permissions to junction table after model is saved
     */
    public function afterSave($insert, $changedAttributes)
    {
        parent::afterSave($insert, $changedAttributes);
        
        // Sync permissions (only if it's not a guest/registration scenario where permission_ids might not be set)
        if ($this->permission_ids !== null) {
            // Remove existing
            Yii::$app->db->createCommand()->delete('user_permissions', ['user_id' => $this->id])->execute();
            
            // Insert new
            if (is_array($this->permission_ids)) {
                foreach ($this->permission_ids as $pId) {
                    if ($pId) {
                        Yii::$app->db->createCommand()->insert('user_permissions', [
                            'user_id' => $this->id,
                            'permission_id' => $pId
                        ])->execute();
                    }
                }
            }
        }
    }

    /**
     * {@inheritdoc}
     */
    public static function findIdentity($id)
    {
        return static::findOne(['id' => $id, 'status' => self::STATUS_ACTIVE]);
    }

    /**
     * {@inheritdoc}
     */
    public static function findIdentityByAccessToken($token, $type = null)
    {
        throw new NotSupportedException('"findIdentityByAccessToken" is not implemented.');
    }

    /**
     * Finds user by username
     *
     * @param string $username
     * @return static|null
     */
    public static function findByUsername($username)
    {
        return static::findOne(['username' => $username, 'status' => self::STATUS_ACTIVE]);
    }

    /**
     * Finds user by password reset token
     *
     * @param string $token password reset token
     * @return static|null
     */
    public static function findByPasswordResetToken($token)
    {
        if (!static::isPasswordResetTokenValid($token)) {
            return null;
        }

        return static::findOne([
            'password_reset_token' => $token,
            'status' => self::STATUS_ACTIVE,
        ]);
    }

    /**
     * Finds user by verification email token
     *
     * @param string $token verify email token
     * @return static|null
     */
    public static function findByVerificationToken($token)
    {
        return static::findOne([
            'verification_token' => $token,
            'status' => self::STATUS_INACTIVE
        ]);
    }

    /**
     * Finds out if password reset token is valid
     *
     * @param string $token password reset token
     * @return bool
     */
    public static function isPasswordResetTokenValid($token)
    {
        if (empty($token)) {
            return false;
        }

        $timestamp = (int) substr($token, strrpos($token, '_') + 1);
        $expire = Yii::$app->params['user.passwordResetTokenExpire'];
        return $timestamp + $expire >= time();
    }

    /**
     * {@inheritdoc}
     */
    public function getId()
    {
        return $this->getPrimaryKey();
    }

    /**
     * {@inheritdoc}
     */
    public function getAuthKey()
    {
        return $this->auth_key;
    }

    /**
     * {@inheritdoc}
     */
    public function validateAuthKey($authKey)
    {
        return $this->getAuthKey() === $authKey;
    }

    /**
     * Validates password
     *
     * @param string $password password to validate
     * @return bool if password provided is valid for current user
     */
    public function validatePassword($password)
    {
        return Yii::$app->security->validatePassword($password, $this->password_hash);
    }

    /**
     * Generates password hash from password and sets it to the model
     *
     * @param string $password
     */
    public function setPassword($password)
    {
        $this->password_hash = Yii::$app->security->generatePasswordHash($password);
    }

    /**
     * Generates "remember me" authentication key
     */
    public function generateAuthKey()
    {
        $this->auth_key = Yii::$app->security->generateRandomString();
    }

    /**
     * Generates new password reset token
     */
    public function generatePasswordResetToken()
    {
        $this->password_reset_token = Yii::$app->security->generateRandomString() . '_' . time();
    }

    /**
     * Generates new token for email verification
     */
    public function generateEmailVerificationToken()
    {
        $this->verification_token = Yii::$app->security->generateRandomString() . '_' . time();
    }

    /**
     * Removes password reset token
     */
    public function removePasswordResetToken()
    {
        $this->password_reset_token = null;
    }
}
