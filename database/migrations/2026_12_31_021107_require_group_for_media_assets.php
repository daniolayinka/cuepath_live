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
        DB::transaction(function (): void {
            $sets = DB::table('media_assets')->whereNull('group_id')->select('user_id', 'kind')->distinct()->get();
            foreach ($sets as $set) {
                [$kind, $name] = match ($set->kind) {
                    'image' => ['image', 'Images'],
                    'video' => ['video', 'Videos'],
                    'slideshow' => ['slideshow', 'Slideshows'],
                    'pdf', 'slides', 'presentation', 'docx' => ['file', 'Documents'],
                    default => throw new RuntimeException('Unknown media kind during group assignment.'),
                };
                $group = ['user_id' => $set->user_id, 'kind' => $kind, 'name' => $name];
                $id = DB::table('media_groups')->where($group)->orderBy('created_at')->orderBy('id')->value('id');
                if ($id === null) {
                    $id = (string) Str::uuid();
                    DB::table('media_groups')->insert([...$group, 'id' => $id, 'created_at' => now(), 'updated_at' => now()]);
                }
                DB::table('media_assets')->whereNull('group_id')->where('user_id', $set->user_id)->where('kind', $set->kind)->update(['group_id' => $id]);
            }
        });
        $this->changeMembership(false);
    }

    public function down(): void
    {
        $this->changeMembership(true);
    }

    private function changeMembership(bool $nullable): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $drop = $nullable ? 'media_assets_required_group_fk' : 'media_assets_group_id_foreign';
            $add = $nullable ? 'media_assets_group_id_foreign' : 'media_assets_required_group_fk';
            $nullability = $nullable ? 'NULL' : 'NOT NULL';
            $onDelete = $nullable ? 'SET NULL' : 'RESTRICT';
            DB::statement("ALTER TABLE media_assets DROP FOREIGN KEY $drop, MODIFY group_id CHAR(36) $nullability, ADD CONSTRAINT $add FOREIGN KEY (group_id) REFERENCES media_groups(id) ON DELETE $onDelete");

            return;
        }
        Schema::table('media_assets', function (Blueprint $table) use ($nullable): void {
            $table->dropForeign(['group_id']);
            $table->uuid('group_id')->nullable($nullable)->change();
            $table->foreign('group_id')->references('id')->on('media_groups')->onDelete($nullable ? 'set null' : 'restrict');
        });
    }
};
