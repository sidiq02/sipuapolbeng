<?php

namespace App\Http\Controllers;

use App\Models\Unit;
use App\Models\User;
use App\Models\Usulan;
use App\Models\UsulanLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $users = User::query()
            ->with('unit')
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$s}%")
                ->orWhere('email', 'like', "%{$s}%")
                ->orWhere('nip', 'like', "%{$s}%")))
            ->when($request->role, fn ($q, $r) => $q->where('role', $r))
            ->when($request->filled('status'), fn ($q) => $q->where('is_active', $request->status === 'aktif'))
            ->orderBy('name')
            ->paginate(15)->withQueryString();

        return view('users.index', compact('users'));
    }

    public function create(): View
    {
        return view('users.form', [
            'user' => new User(['role' => User::ROLE_PENGUSUL, 'is_active' => true]),
            'units' => Unit::options(),
            'opsiWadir' => User::WADIR_BIDANG,
        ]);
    }

    /**
     * Aturan validasi untuk data pengguna.
     *
     * @return array<string, mixed>
     */
    public function rules(?User $user = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'password' => [$user ? 'nullable' : 'required', 'confirmed', Password::min(8)],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'wadir_bidang' => [
                'nullable',
                'required_if:role,'.User::ROLE_WADIR,
                Rule::in(User::WADIR_PILIHAN),
            ],
            'unit_id' => ['nullable', 'required_if:role,'.User::ROLE_PENGUSUL, Rule::exists('units', 'id')],
            'nama_lengkap' => ['nullable', 'string', 'max:255'],
            'nip' => ['nullable', 'regex:/^[0-9]{8,20}$/'],
            'jabatan' => ['nullable', 'string', 'max:255'],
            'no_hp' => ['nullable', 'regex:/^(\+62|62|0)[0-9]{8,13}$/'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * Pesan kustom untuk validasi data pengguna.
     *
     * @return array<string, string>
     */
    public function validationMessages(): array
    {
        return [
            'unit_id.required_if' => 'Unit kerja wajib dipilih untuk peran Pengusul.',
            'wadir_bidang.required_if' => 'Bidang tugas Wadir wajib dipilih untuk peran Wakil Direktur.',
            'wadir_bidang.in' => 'Pilihan Wadir bidang harus wadir_1, wadir_2, atau wadir_3.',
            'nip.regex' => 'NIP hanya berisi 8–20 digit angka.',
            'no_hp.regex' => 'Nomor HP tidak valid (contoh: 081234567890).',
        ];
    }

    /**
     * Validasi data input pengguna sebelum disimpan atau diperbarui.
     *
     * @return array<string, mixed>
     */
    public function validateUser(Request $request, ?User $user = null): array
    {
        $role = $request->input('role');
        $rawWadirBidang = $request->input('wadir_bidang');

        $request->merge([
            'email' => strtolower(trim((string) $request->email)),
            'is_active' => $request->boolean('is_active'),
            'unit_id' => $request->unit_id ?: null,
            'nip' => $request->nip ? preg_replace('/\s+/', '', $request->nip) : null,
            'wadir_bidang' => $role === User::ROLE_WADIR
                ? ($rawWadirBidang !== null && trim((string) $rawWadirBidang) !== '' ? trim((string) $rawWadirBidang) : null)
                : null,
        ]);

        $validator = Validator::make(
            $request->all(),
            $this->rules($user),
            $this->validationMessages(),
            [
                'wadir_bidang' => 'bidang Wadir',
                'unit_id' => 'unit kerja',
            ]
        );

        $validator->after(function ($v) use ($request, $user) {
            if ($user && $user->is($request->user())) {
                if ($request->input('role') !== User::ROLE_ADMIN) {
                    $v->errors()->add('role', 'Anda tidak bisa mengubah peran akun Anda sendiri.');
                }
                if (! $request->boolean('is_active')) {
                    $v->errors()->add('is_active', 'Anda tidak bisa menonaktifkan akun Anda sendiri.');
                }
            }
        });

        return $validator->validate();
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateUser($request);

        $wadirBidang = $validated['wadir_bidang'] ?? null;
        $saveData = $this->filterUserData($validated);
        $saveData['email_verified_at'] = now();

        $user = DB::transaction(function () use ($saveData, $wadirBidang) {
            $user = User::create($saveData);

            if ($wadirBidang !== null) {
                $user->simpanWadirBidang($wadirBidang);
            }

            return $user;
        });

        return redirect()->route('users.index')->with('success', "Pengguna {$user->name} berhasil ditambahkan.");
    }

    public function edit(User $user): View
    {
        // Unit yang sedang dipakai tetap tampil walau sudah nonaktif.
        $units = Unit::options();
        if ($user->unit && ! isset($units[$user->unit_id])) {
            $units[$user->unit_id] = "{$user->unit->unit_id} — {$user->unit->nama_unit} (nonaktif)";
        }

        $opsiWadir = User::WADIR_BIDANG;

        return view('users.form', compact('user', 'units', 'opsiWadir'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $validated = $this->validateUser($request, $user);

        if (empty($validated['password'])) {
            unset($validated['password']);
        }

        $wadirBidang = array_key_exists('wadir_bidang', $validated) ? $validated['wadir_bidang'] : null;
        $saveData = $this->filterUserData($validated);

        DB::transaction(function () use ($user, $saveData, $wadirBidang, $request) {
            $user->update($saveData);

            if ($wadirBidang !== null || $request->has('wadir_bidang')) {
                $user->simpanWadirBidang($wadirBidang);
            }
        });

        return redirect()->route('users.index')->with('success', "Pengguna {$user->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->with('error', 'Anda tidak bisa menghapus akun Anda sendiri.');
        }

        if (Usulan::withTrashed()->where('user_id', $user->id)->exists()
            || UsulanLog::where('user_id', $user->id)->exists()) {
            return back()->with('error', "{$user->name} sudah tercatat di usulan. Nonaktifkan akunnya, jangan dihapus.");
        }

        $user->hapusWadirBidang();
        $user->delete();

        return redirect()->route('users.index')->with('success', "Pengguna {$user->name} berhasil dihapus.");
    }

    /**
     * Saring data agar sesuai dengan skema tabel users di database.
     * Kolom wadir_bidang tidak ditulis langsung ke tabel users jika kolom
     * belum ada pada skema database saat ini.
     */
    private function filterUserData(array $data): array
    {
        if (! User::hasWadirBidangColumn()) {
            unset($data['wadir_bidang']);
        }

        return $data;
    }
}
