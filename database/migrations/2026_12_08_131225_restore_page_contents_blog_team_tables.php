<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Page contents, blog posts, and team members were removed along with other
 * non-marketplace features. This migration recreates those tables for
 * databases that already ran 2026_11_19_000003_remove_non_marketplace_features
 * and re-registers the granular permissions that migration removed.
 */
return new class extends Migration
{
    /** @var array<string, array{name: string, module: string}> */
    private array $permissions = [
        // Page Content permissions
        'content_manage' => ['name' => 'Manage Page Content', 'module' => 'content'],
        'page_content_view' => ['name' => 'View Page Content', 'module' => 'content'],
        'page_content_create' => ['name' => 'Create Page Content', 'module' => 'content'],
        'page_content_edit' => ['name' => 'Edit Page Content', 'module' => 'content'],
        'page_content_delete' => ['name' => 'Delete Page Content', 'module' => 'content'],

        // Blog Post permissions
        'blog_post_view' => ['name' => 'View Blog Posts', 'module' => 'blog'],
        'blog_post_create' => ['name' => 'Create Blog Posts', 'module' => 'blog'],
        'blog_post_edit' => ['name' => 'Edit Blog Posts', 'module' => 'blog'],
        'blog_post_delete' => ['name' => 'Delete Blog Posts', 'module' => 'blog'],
        'blog_post_publish' => ['name' => 'Publish Blog Posts', 'module' => 'blog'],

        // Team Member permissions
        'team_member_view' => ['name' => 'View Team Members', 'module' => 'team'],
        'team_member_create' => ['name' => 'Create Team Members', 'module' => 'team'],
        'team_member_edit' => ['name' => 'Edit Team Members', 'module' => 'team'],
        'team_member_delete' => ['name' => 'Delete Team Members', 'module' => 'team'],
    ];

    public function up(): void
    {
        $this->createTables();
        $this->restorePermissions();
    }

    public function down(): void
    {
        // Intentionally not dropping tables here — they may have data.
    }

    private function createTables(): void
    {
        // page_contents table
        if (! Schema::hasTable('page_contents')) {
            Schema::create('page_contents', function (Blueprint $table) {
                $table->id();
                $table->string('page')->index();
                $table->string('section')->index();
                $table->string('label')->nullable();
                $table->string('type')->default('text');
                $table->text('value')->nullable();
                $table->json('options')->nullable();
                $table->integer('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['page', 'section']);
            });
        }

        // posts table (blog)
        if (! Schema::hasTable('posts')) {
            Schema::create('posts', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->string('slug')->unique();
                $table->string('category')->nullable();
                $table->text('excerpt')->nullable();
                $table->longText('body')->nullable();
                $table->string('image')->nullable();
                $table->string('image_alt')->nullable();
                $table->string('status')->default('published');
                $table->boolean('is_featured')->default(false);
                $table->timestamp('published_at')->nullable();
                $table->foreignId('author_id')->nullable()->constrained('admin_users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['status', 'published_at']);
                $table->index('category');
            });
        }

        // team_members table
        if (! Schema::hasTable('team_members')) {
            Schema::create('team_members', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('role')->nullable();
                $table->string('photo')->nullable();
                $table->text('bio')->nullable();
                $table->boolean('is_active')->default(true);
                $table->integer('sort_order')->default(0);
                $table->timestamps();
            });
        }
    }

    private function restorePermissions(): void
    {
        if (! Schema::hasTable('admin_permissions') || ! Schema::hasTable('admin_role_permissions')) {
            return;
        }

        foreach ($this->permissions as $slug => $permission) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id');

            if (! $permissionId) {
                $permissionId = DB::table('admin_permissions')->insertGetId([
                    'name' => $permission['name'],
                    'slug' => $slug,
                    'module' => $permission['module'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->assign('super_admin', (int) $permissionId);
        }

        // Content manager gets all content permissions
        $contentSlugs = [
            'content_manage',
            'page_content_view',
            'page_content_create',
            'page_content_edit',
            'page_content_delete',
        ];
        $contentIds = DB::table('admin_permissions')
            ->whereIn('slug', $contentSlugs)
            ->pluck('id');
        foreach ($contentIds as $permissionId) {
            $this->assign('content_manager', (int) $permissionId);
        }

        // Blog editor gets blog post permissions
        $blogSlugs = [
            'blog_post_view',
            'blog_post_create',
            'blog_post_edit',
            'blog_post_publish',
        ];
        $blogIds = DB::table('admin_permissions')
            ->whereIn('slug', $blogSlugs)
            ->pluck('id');
        foreach ($blogIds as $permissionId) {
            $this->assign('blog_editor', (int) $permissionId);
        }

        // Team manager gets team member permissions
        $teamSlugs = [
            'team_member_view',
            'team_member_create',
            'team_member_edit',
            'team_member_delete',
        ];
        $teamIds = DB::table('admin_permissions')
            ->whereIn('slug', $teamSlugs)
            ->pluck('id');
        foreach ($teamIds as $permissionId) {
            $this->assign('team_manager', (int) $permissionId);
        }
    }

    private function assign(string $role, int $permissionId): void
    {
        $exists = DB::table('admin_role_permissions')
            ->where('role', $role)
            ->where('permission_id', $permissionId)
            ->exists();

        if ($exists) {
            return;
        }

        DB::table('admin_role_permissions')->insert([
            'role' => $role,
            'permission_id' => $permissionId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
