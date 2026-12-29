<?php

declare(strict_types=1);

namespace App\Modules\Scoring\Services;

/**
 * Validates Ecuadorian cédula (Modulo 10) and natural/legal RUC formats.
 */
class EcuadorIdValidator
{
    public function isValidCedula(string $cedula): bool
    {
        if (! preg_match('/^\d{10}$/', $cedula)) {
            return false;
        }

        $province = (int) substr($cedula, 0, 2);
        if (($province < 1 || $province > 24) && $province !== 30) {
            return false;
        }

        $thirdDigit = (int) $cedula[2];
        if ($thirdDigit >= 6) {
            return false;
        }

        $coefficients = [2, 1, 2, 1, 2, 1, 2, 1, 2];
        $sum = 0;

        for ($i = 0; $i < 9; $i++) {
            $val = ((int) $cedula[$i]) * $coefficients[$i];
            if ($val >= 10) {
                $val -= 9;
            }
            $sum += $val;
        }

        $verifier = (10 - ($sum % 10)) % 10;

        return $verifier === (int) $cedula[9];
    }

    public function isValidRuc(string $ruc): bool
    {
        if (! preg_match('/^\d{13}$/', $ruc)) {
            return false;
        }

        $establishment = substr($ruc, 10, 3);
        if ($establishment === '000') {
            return false;
        }

        $thirdDigit = (int) $ruc[2];
        if ($thirdDigit < 6) {
            return $this->isValidCedula(substr($ruc, 0, 10));
        }

        // Public (6) and private (9) society RUCs: structural check
        $province = (int) substr($ruc, 0, 2);

        return ($province >= 1 && $province <= 24) && in_array($thirdDigit, [6, 9], true);
    }

    public function generateSyntheticCedula(int $province = 23, int $seed = 100001): string
    {
        $prov = str_pad((string) max(1, min(24, $province)), 2, '0', STR_PAD_LEFT);
        $body = str_pad((string) ($seed % 999999), 6, '0', STR_PAD_LEFT);
        $partial = $prov.'0'.$body; // third digit 0 => natural person

        $coefficients = [2, 1, 2, 1, 2, 1, 2, 1, 2];
        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $val = ((int) $partial[$i]) * $coefficients[$i];
            if ($val >= 10) {
                $val -= 9;
            }
            $sum += $val;
        }
        $verifier = (10 - ($sum % 10)) % 10;

        return $partial.$verifier;
    }
}
