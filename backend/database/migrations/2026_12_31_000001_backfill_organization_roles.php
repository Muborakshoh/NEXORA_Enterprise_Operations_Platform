<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Roles were never assigned. Every user without one becomes a member, except the
 * earliest active user of an organization that has no owner yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            INSERT INTO organization_user (id, organization_id, user_id, role, created_at, updated_at)
            SELECT gen_random_uuid(), organization_id, id, 'member', now(), now()
            FROM users
            WHERE organization_id IS NOT NULL
            ON CONFLICT (organization_id, user_id) DO NOTHING
        SQL);

        DB::statement(<<<'SQL'
            UPDATE organization_user SET role = 'owner', updated_at = now()
            WHERE id IN (
                SELECT DISTINCT ON (m.organization_id) m.id
                FROM organization_user m
                JOIN users u ON u.id = m.user_id AND u.organization_id = m.organization_id
                WHERE u.deleted_at IS NULL
                  AND NOT EXISTS (
                      SELECT 1 FROM organization_user o
                      WHERE o.organization_id = m.organization_id AND o.role = 'owner'
                  )
                ORDER BY m.organization_id, u.created_at, u.id
            )
        SQL);
    }

    public function down(): void
    {
        // Roles assigned since then cannot be told apart from the backfilled ones.
    }
};
