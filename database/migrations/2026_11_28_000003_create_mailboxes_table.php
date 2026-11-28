<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Varios buzones de correo por usuario (spec 011).
 * Si el .env ya tiene un buzón IMAP (spec 010), se registra aquí y se asigna a
 * los admin para que nada se pierda al desplegar.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('mailboxes', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('name')->nullable();
            $table->text('password'); // cifrada con APP_KEY (cast "encrypted")
            $table->string('imap_host')->nullable();
            $table->unsignedSmallInteger('imap_port')->nullable();
            $table->string('imap_encryption', 10)->nullable();
            $table->string('sent_folder')->nullable();
            $table->boolean('for_everyone')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('mailbox_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mailbox_id')->constrained('mailboxes')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unique(['mailbox_id', 'user_id']);
        });

        Schema::table('email_logs', function (Blueprint $table) {
            $table->foreignId('mailbox_id')->nullable()->after('user_id')->constrained('mailboxes')->nullOnDelete();
        });

        $username = config('mailbox.username');
        $password = config('mailbox.password');

        if ($username && $password && ! DB::table('mailboxes')->exists()) {
            $id = DB::table('mailboxes')->insertGetId([
                'email' => strtolower($username),
                'name' => null,
                'password' => Crypt::encryptString($password),
                'sent_folder' => config('mailbox.sent_folder'),
                'for_everyone' => false,
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach (DB::table('users')->where('rol', 'admin')->pluck('id') as $userId) {
                DB::table('mailbox_user')->insert(['mailbox_id' => $id, 'user_id' => $userId]);
            }
        }
    }

    public function down()
    {
        Schema::table('email_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('mailbox_id');
        });
        Schema::dropIfExists('mailbox_user');
        Schema::dropIfExists('mailboxes');
    }
};
