<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->index(['project_id', 'status'], 'tasks_project_id_status_index');
            $table->index('created_at', 'tasks_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            // MySQL needs an index starting with project_id to back the foreign key,
            // so drop the foreign key first and recreate it after the indexes are gone.
            $table->dropForeign(['project_id']);
            $table->dropIndex('tasks_created_at_index');
            $table->dropIndex('tasks_project_id_status_index');
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
        });
    }
};
