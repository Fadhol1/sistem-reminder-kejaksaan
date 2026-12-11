<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Support\Facades\Storage;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'nip',
        'nrp',
        'nomor_hp',
        'pangkat_golongan',
        'password',
        'role',
        'jabatan',
        'urutan_pegawai',
        'foto_profil',
        'is_active',
        'deactivated_at',
        'deactivated_reason',
    ];

    /**
     * Default attribute values for newly instantiated models.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'deactivated_at' => 'datetime',
            'urutan_pegawai' => 'integer',
        ];
    }

    /**
     * Set urutan_pegawai otomatis saat user baru dibuat jika tidak diisi manual.
     */
    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if (!array_key_exists('urutan_pegawai', $user->attributes) || $user->attributes['urutan_pegawai'] === null) {
                $user->urutan_pegawai = self::detectUrutanFromJabatan($user->jabatan, $user->role);
            }
        });
    }

    /**
     * Deteksi posisi hierarki struktural Kejaksaan Negeri berdasarkan teks jabatan & role
     * (tahan terhadap pergantian pejabat/Kasi karena tidak bergantung pada nama orang).
     */
    public static function detectUrutanFromJabatan(?string $jabatan, ?string $role = null): int
    {
        $normalized = mb_strtolower(trim((string) preg_replace('/\s+/', ' ', (string) $jabatan)));

        if ($normalized !== '') {
            // 1. Kepala Kejaksaan Negeri (bukan "pada Kejaksaan Negeri" milik jabatan bawahan)
            $isSubUnit = str_contains($normalized, 'subbagian')
                || str_contains($normalized, 'kasubbag')
                || str_contains($normalized, 'kasubag')
                || str_contains($normalized, 'seksi')
                || str_contains($normalized, 'subseksi')
                || str_contains($normalized, 'kasubsi')
                || str_contains($normalized, 'urusan')
                || str_contains($normalized, 'kaur')
                || str_contains($normalized, 'wakil');

            if (!$isSubUnit && (str_contains($normalized, 'kepala kejaksaan') || preg_match('/\bkajari\b/', $normalized))) {
                return 1;
            }

            // 2. Eselon IV: Kasubbag Pembinaan & Para Kepala Seksi (pastikan bukan Subseksi/Urusan)
            $isEselonV = str_contains($normalized, 'subseksi')
                || str_contains($normalized, 'kasubsi')
                || str_contains($normalized, 'urusan')
                || (bool) preg_match('/\bkaur\b/', $normalized);

            if (!$isEselonV) {
                if (str_contains($normalized, 'kepala subbagian pembinaan') || str_contains($normalized, 'kasubbagbin') || str_contains($normalized, 'kasubagbin') || str_contains($normalized, 'kepala subbag')) {
                    return 2;
                }
                if (str_contains($normalized, 'kepala seksi intel') || preg_match('/\bkasi\s+intel/', $normalized)) {
                    return 3;
                }
                if (str_contains($normalized, 'kepala seksi tindak pidana umum') || str_contains($normalized, 'kepala seksi pidana umum') || preg_match('/\bkasi\s+(tindak\s+)?pidana\s+umum\b/', $normalized) || preg_match('/\bkasi\s+pidum\b/', $normalized) || str_contains($normalized, 'kasipidum')) {
                    return 4;
                }
                if (str_contains($normalized, 'kepala seksi tindak pidana khusus') || str_contains($normalized, 'kepala seksi pidana khusus') || preg_match('/\bkasi\s+(tindak\s+)?pidana\s+khusus\b/', $normalized) || preg_match('/\bkasi\s+pidsus\b/', $normalized) || str_contains($normalized, 'kasipidsus')) {
                    return 5;
                }
                if (str_contains($normalized, 'kepala seksi perdata') || preg_match('/\bkasi\s+datun\b/', $normalized) || str_contains($normalized, 'kasidatun')) {
                    return 6;
                }
                if (str_contains($normalized, 'pemulihan aset') || str_contains($normalized, 'pengelolaan barang bukti') || str_contains($normalized, 'kepala seksi barang bukti') || str_contains($normalized, 'papbb') || str_contains($normalized, 'pb3r') || preg_match('/\bkasi\s+bb\b/', $normalized)) {
                    return 7;
                }
                if (str_contains($normalized, 'kepala seksi') || preg_match('/\bkasi\b/', $normalized)) {
                    return 8;
                }
            }

            // 3. Eselon V: Para Kepala Urusan (Kaur) & Kepala Subseksi (Kasubsi)
            if (str_contains($normalized, 'kepala urusan perlengkapan')) {
                return 10;
            }
            if (str_contains($normalized, 'kepala urusan tata usaha')) {
                return 11;
            }
            if (str_contains($normalized, 'kepala urusan') || preg_match('/\bkaur\b/', $normalized)) {
                return 12;
            }
            if (str_contains($normalized, 'kepala subseksi ii')) {
                return 14;
            }
            if (preg_match('/kepala subseksi i\b/', $normalized)) {
                return 13;
            }
            if (str_contains($normalized, 'kepala subseksi prapenuntutan')) {
                return 15;
            }
            if (str_contains($normalized, 'kepala subseksi penuntutan, eksekusi')) {
                return 16;
            }
            if (str_contains($normalized, 'kepala subseksi penyidikan')) {
                return 17;
            }
            if (str_contains($normalized, 'kepala subseksi penuntutan, upaya hukum')) {
                return 18;
            }
            if (str_contains($normalized, 'kepala subseksi perdata')) {
                return 19;
            }
            if (str_contains($normalized, 'kepala subseksi pertimbangan hukum')) {
                return 20;
            }
            if (str_contains($normalized, 'kepala subseksi') || preg_match('/\bkasubsi\b/', $normalized)) {
                return 21;
            }

            // 4. Jaksa Fungsional & Calon Jaksa -> Pegawai lainnya
            if (str_contains($normalized, 'calon jaksa') || str_contains($normalized, 'penelaah penuntutan')) {
                return 80;
            }
            if (str_contains($normalized, 'jaksa utama') || str_contains($normalized, 'jaksa madya')) {
                return 50;
            }
            if (str_contains($normalized, 'jaksa muda')) {
                return 60;
            }
            if (str_contains($normalized, 'jaksa pratama') || str_contains($normalized, 'jaksa ahli pertama') || str_contains($normalized, 'ajun jaksa')) {
                return 70;
            }
        }

        // Fallback jika kolom jabatan kosong/umum namun role adalah Kasi PIDUM
        if ($role === 'kasipidum') {
            return 4;
        }

        return 100;
    }

    /**
     * Scope pengurutan baku pegawai: aktif dulu, lalu urutan hierarki jabatan, lalu ID.
     */
    public function scopeOrderedByHierarchy($query)
    {
        return $query->orderByDesc('is_active')
            ->orderBy('urutan_pegawai', 'asc')
            ->orderBy('id', 'asc');
    }

    /**
     * Relasi ke perkara di mana user ditugaskan sebagai Jaksa (berdasarkan nama).
     */
    public function perkaraJaksa(): HasMany
    {
        return $this->hasMany(Perkara::class, 'jaksa', 'name');
    }

    /**
     * Relasi Many-to-Many perkara jika user adalah Jaksa (berdasarkan id via pivot perkaras_jaksa).
     */
    public function perkaras(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Perkara::class, 'perkara_jaksa', 'jaksa_id', 'perkara_id');
    }

    /**
     * Relasi ke perkara di mana user ditugaskan sebagai Penyidik (berdasarkan nama).
     */
    public function perkaraPenyidik(): HasMany
    {
        return $this->hasMany(Perkara::class, 'penyidik', 'name');
    }

    /**
     * Role checking helpers
     */
    public function isPidum(): bool
    {
        return $this->role === 'pidum';
    }

    public function isKasiPidum(): bool
    {
        return $this->role === 'kasipidum';
    }

    public function isJaksa(): bool
    {
        return $this->role === 'jaksa';
    }

    /**
     * Role dengan hak monitoring seluruh perkara (Admin Pidum & Kasi Pidum).
     * Kasi Pidum tetap read-only terhadap mutasi data dan aksi tahapan.
     */
    public function canMonitorAllPerkara(): bool
    {
        return $this->isPidum() || $this->isKasiPidum();
    }

    /** 
     * Helper method untuk mengecek apakah user aktif
     */
    public function isActive(): bool
    {
        return (bool) ($this->is_active ?? true);
    }
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * @deprecated Role penyidik telah dihapus dari sistem (penyidik adalah entitas eksternal)
     */
    public function isPenyidik(): bool
    {
        return false;
    }

    /**
     * Relasi ke seluruh token perangkat FCM yang terdaftar untuk user ini.
     */
    public function deviceTokens(): HasMany
    {
        return $this->hasMany(UserDeviceToken::class, 'user_id');
    }

    /**
     * Relasi ke token perangkat FCM yang masih aktif.
     */
    public function activeDeviceTokens(): HasMany
    {
        return $this->hasMany(UserDeviceToken::class, 'user_id')->where('is_active', true);
    }

    /**
     * Relasi ke seluruh riwayat/log push notification untuk user ini.
     */
    public function notificationLogs(): HasMany
    {
        return $this->hasMany(PushNotificationLog::class, 'user_id');
    }

    protected $appends = [
        'foto_profil_url',
        'foto_profile_url',
    ];

    /**
     * Menghasilkan URL lengkap foto profil (HTTP/HTTPS)
     */
    public function getFotoProfilUrlAttribute(): ?string
    {
        if (!$this->foto_profil) {
            return null;
        }

        return Storage::disk('public')->url($this->foto_profil);
    }

    /**
     * Alias bahasa Inggris untuk kompatibilitas aplikasi mobile
     */
    public function getFotoProfileUrlAttribute(): ?string
    {
        return $this->foto_profil_url;
    }
}
