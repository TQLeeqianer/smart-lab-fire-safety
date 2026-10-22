<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asset_types', function (Blueprint $table): void {
            $table->string('category_code', 24)->nullable()->after('category');
            $table->string('type_code', 48)->nullable()->unique()->after('category_code');
        });
        Schema::table('assets', function (Blueprint $table): void {
            $table->string('asset_code', 64)->nullable()->unique()->after('asset_type_id');
        });

        $usedTypeCodes = [];
        foreach (DB::table('asset_types')->orderBy('id')->get() as $type) {
            $categoryCode = $this->segment($type->category);
            $baseTypeCode = $categoryCode.'-'.$this->segment($type->name);
            $typeCode = $baseTypeCode;
            $suffix = 2;
            while (in_array($typeCode, $usedTypeCodes, true)) {
                $typeCode = $baseTypeCode.$suffix++;
            }
            $usedTypeCodes[] = $typeCode;
            DB::table('asset_types')->where('id', $type->id)->update([
                'category_code' => $categoryCode,
                'type_code' => $typeCode,
            ]);

            foreach (DB::table('assets')->where('asset_type_id', $type->id)->orderBy('id')->pluck('id')->values() as $index => $assetId) {
                DB::table('assets')->where('id', $assetId)->update([
                    'asset_code' => sprintf('%s-%03d', $typeCode, $index + 1),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('assets', fn (Blueprint $table) => $table->dropColumn('asset_code'));
        Schema::table('asset_types', fn (Blueprint $table) => $table->dropColumn(['category_code', 'type_code']));
    }

    private function segment(string $value): string
    {
        return Str::upper(Str::substr(Str::of($value)->ascii()->replaceMatches('/[^A-Za-z0-9]+/', '')->toString(), 0, 4));
    }
};
