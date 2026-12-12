<?php

declare(strict_types=1);

namespace Modules\DocType\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Modules\DocType\Registry\DocTypeRegistry;
use Modules\DocType\Support\DocTypeDefinition;
use Modules\DocType\Support\FieldDefinition;
use Modules\DocType\Support\FieldType;

/**
 * Writes a tenant migration for a DocType's table from its JSON definition.
 *
 *   php artisan doctype:migration Deal
 *
 * Review the file before committing it: the definition is the starting
 * point, the migration is what runs on customer databases.
 */
class MakeDocTypeMigrationCommand extends Command
{
    protected $signature = 'doctype:migration {doctype : DocType name, e.g. Deal}';

    protected $description = 'Generate a tenant migration for a DocType table from its definition';

    public function handle(DocTypeRegistry $registry, Filesystem $files): int
    {
        $definition = $registry->base()[(string) $this->argument('doctype')] ?? null;

        if ($definition === null) {
            $this->components->error('Unknown DocType. Known: '.implode(', ', $registry->names()));

            return self::FAILURE;
        }

        $path = database_path(sprintf('migrations/tenant/%s_create_%s_table.php', date('Y_m_d_His'), $definition->table));
        $files->put($path, $this->migration($definition, $registry));

        $this->components->info("Created {$path}");

        return self::SUCCESS;
    }

    public function migration(DocTypeDefinition $definition, DocTypeRegistry $registry): string
    {
        $columns = [];

        foreach ($definition->columnFields() as $field) {
            if ($field->name === 'owner_id') {
                continue; // added with the fixed columns below
            }

            $columns[] = '            '.$this->column($field, $registry).';';
        }

        $columns = implode("\n", $columns);
        $table = $definition->table;

        return <<<PHP
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * {$definition->name} — generated from its DocType definition.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('{$table}', function (Blueprint \$table): void {
            \$table->id();
            \$table->string('number')->unique();

{$columns}

            \$table->foreignId('owner_id')->nullable()->index()->constrained('users')->nullOnDelete();
            \$table->jsonb('custom')->nullable();
            \$table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            \$table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            \$table->timestamps();
            \$table->softDeletes();

            // GIN (JSON search) indexes exist on PostgreSQL only.
            if (Schema::getConnection()->getDriverName() === 'pgsql') {
                \$table->index('custom', '{$table}_custom_gin', 'gin');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('{$table}');
    }
};

PHP;
    }

    private function column(FieldDefinition $field, DocTypeRegistry $registry): string
    {
        $name = $field->name;

        if ($field->type === FieldType::Link) {
            $target = $field->target === 'User' ? 'users' : $registry->base()[(string) $field->target]->table;

            return sprintf(
                "\$table->foreignId('%s')%s->constrained('%s')%s",
                $name,
                $field->required ? '' : '->nullable()->index()',
                $target,
                $field->required ? '->restrictOnDelete()' : '->nullOnDelete()',
            );
        }

        $column = match ($field->type) {
            FieldType::Data => $field->length ? "\$table->string('{$name}', {$field->length})" : "\$table->string('{$name}')",
            FieldType::Text, FieldType::TextEditor => "\$table->text('{$name}')",
            FieldType::Int => "\$table->integer('{$name}')",
            FieldType::Float => "\$table->double('{$name}')",
            FieldType::Currency => "\$table->decimal('{$name}', 18, 4)",
            FieldType::Percent => "\$table->decimal('{$name}', 7, 4)",
            FieldType::Date => "\$table->date('{$name}')",
            FieldType::Datetime => "\$table->timestamp('{$name}')",
            FieldType::Check => "\$table->boolean('{$name}')->default(".($field->default ? 'true' : 'false').')',
            FieldType::Select, FieldType::Attach, FieldType::Email => "\$table->string('{$name}')",
            FieldType::Phone => "\$table->string('{$name}', 32)",
            FieldType::Table => '',
        };

        if (! $field->required && $field->type !== FieldType::Check) {
            $column .= '->nullable()';
        }

        if ($field->default !== null && $field->type !== FieldType::Check) {
            $column .= '->default('.var_export($field->default, true).')';
        }

        if ($field->unique) {
            $column .= '->unique()';
        } elseif ($field->inFilter) {
            $column .= '->index()';
        }

        return $column;
    }
}
