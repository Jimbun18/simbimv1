<?php

use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureStructuralPermission;
use App\Http\Middleware\PreventSupervisorWrite;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        __DIR__.'/../app/Console/Commands',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureRole::class,
            'permission' => EnsureStructuralPermission::class,
            'readonly.pengawas' => PreventSupervisorWrite::class,
        ]);

        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return null;
            }
            return '/login';
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (\Illuminate\Database\QueryException $e, Request $request) {
            if (!$request->is('api/*') && !$request->expectsJson()) {
                return null;
            }

            $errno = (int) ($e->errorInfo[1] ?? 0);
            $rawMsg = (string) ($e->errorInfo[2] ?? $e->getMessage());

            $fieldLabels = [
                'email' => 'Email',
                'username' => 'Username',
                'nik' => 'NIK',
                'nip' => 'NIP',
                'nuptk' => 'NUPTK',
                'nis' => 'NIS',
                'nisn' => 'NISN',
                'no_hp' => 'No. HP / WhatsApp',
                'kode' => 'Kode',
                'nama' => 'Nama',
                'nomor_pendaftaran' => 'Nomor Pendaftaran',
                'nomor_surat' => 'Nomor Surat',
            ];

            $humanizeKey = static function (string $key) use ($fieldLabels): string {
                $k = strtolower($key);
                foreach ($fieldLabels as $col => $label) {
                    if (str_contains($k, $col)) {
                        return $label;
                    }
                }
                return ucwords(str_replace(['_', '.'], ' ', $key));
            };

            // 1062: Duplicate entry 'val' for key 'table.index_unique'
            if ($errno === 1062) {
                $val = '';
                $key = '';
                if (preg_match("/Duplicate entry '([^']*)' for key '([^']*)'/i", $rawMsg, $m)) {
                    $val = $m[1];
                    $key = $m[2];
                }
                $label = $key ? $humanizeKey($key) : 'data tersebut';
                $msg = $val !== ''
                    ? "{$label} \"{$val}\" sudah terdaftar di sistem (duplikat). Silakan gunakan {$label} lain atau periksa data/akun lama yang mungkin sudah pernah dibuat."
                    : "Data duplikat terdeteksi pada {$label}. Silakan periksa kembali isian Anda.";

                return response()->json([
                    'success' => false,
                    'message' => $msg,
                    'error_code' => 'DUPLICATE_ENTRY',
                ], 422);
            }

            // 1451: Foreign key constraint prevents delete/update
            if ($errno === 1451) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data tidak dapat dihapus atau diubah karena masih digunakan oleh data lain di sistem.',
                    'error_code' => 'FOREIGN_KEY_IN_USE',
                ], 409);
            }

            // 1452: Foreign key reference not found
            if ($errno === 1452) {
                return response()->json([
                    'success' => false,
                    'message' => 'Referensi data yang dipilih tidak ditemukan atau tidak valid. Silakan muat ulang halaman lalu pilih ulang.',
                    'error_code' => 'FOREIGN_KEY_MISSING',
                ], 422);
            }

            // 1048 / 1364: Null / missing required column
            if ($errno === 1048 || $errno === 1364) {
                $col = 'wajib';
                if (preg_match("/(?:Column|Field) '([^']+)'/i", $rawMsg, $m)) {
                    $col = $humanizeKey($m[1]);
                }
                return response()->json([
                    'success' => false,
                    'message' => "Kolom {$col} wajib diisi dan tidak boleh kosong.",
                    'error_code' => 'REQUIRED_COLUMN',
                ], 422);
            }

            // 1406: Data too long
            if ($errno === 1406) {
                $col = 'isian';
                if (preg_match("/column '([^']+)'/i", $rawMsg, $m)) {
                    $col = $humanizeKey($m[1]);
                }
                return response()->json([
                    'success' => false,
                    'message' => "Isian pada kolom {$col} terlalu panjang. Mohon dipersingkat.",
                    'error_code' => 'DATA_TOO_LONG',
                ], 422);
            }

            return null;
        });
    })->create();
