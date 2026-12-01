<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class RenameCatUsuariosToUsers extends Migration
{
    private const DATABASE = 'remote-check-web';

    // Old name => [new name, MariaDB type, nullability, default, extra].
    private const COLUMNS = [
        'id_usuario' => ['user_id', 'int(11)', 'NO', null, 'auto_increment'],
        'benerfc' => ['rfc', 'varchar(20)', 'YES', 'NULL', ''],
        'benecurp' => ['curp', 'varchar(18)', 'NO', "'N/A'", ''],
        'cbenprimerapellido' => ['first_last_name', 'varchar(75)', 'YES', 'NULL', ''],
        'cbensegundoapellido' => ['second_last_name', 'varchar(75)', 'YES', 'NULL', ''],
        'cbennombre' => ['user_names', 'varchar(100)', 'YES', 'NULL', ''],
        'benecp' => ['zip_code', 'varchar(8)', 'YES', 'NULL', ''],
        'benecorreo' => ['email', 'tinytext', 'YES', 'NULL', ''],
        'benetelefono' => ['phone_number', 'varchar(10)', 'YES', 'NULL', ''],
        'benefoto' => ['photo_name', 'varchar(15)', 'NO', "'sinFoto.png'", ''],
        'edo_usuario' => ['user_state', 'char(1)', 'NO', "'A'", ''],
        'fec_alta' => ['created_at', 'datetime', 'YES', 'NULL', ''],
        'fec_edit' => ['updated_at', 'timestamp', 'NO', 'current_timestamp()', 'on update current_timestamp()'],
        'password' => ['password', 'varchar(255)', 'NO', null, ''],
        'rol' => ['role', "enum('USER','OPERADOR','ADMIN')", 'NO', "'USER'", ''],
        'periodo_numero' => ['verified_period', 'varchar(10)', 'YES', 'NULL', ''],
        'ya_verificado' => ['verified', 'char(1)', 'YES', 'NULL', ''],
        'ultima_acreditacion_id' => ['last_attendance_id', 'int(10) unsigned', 'YES', 'NULL', ''],
        'face_id' => ['face_id', 'varchar(50)', 'YES', 'NULL', ''],
        'benenombre' => ['full_name', 'varchar(250)', 'YES', 'NULL', 'VIRTUAL GENERATED'],
        'benapellidonom' => ['full_name_by_lastnames', 'varchar(250)', 'YES', 'NULL', 'VIRTUAL GENERATED'],
    ];

    private const FOREIGN_KEYS = [
        ['ctrl_acreditaciones', 'fk_acred_operario', 'operario_id'],
        ['ctrl_acreditaciones', 'fk_acred_usuario', 'usuario_id'],
        ['ctrl_acreditaciones_motivos', 'fk_motivo_operario', 'operario_id'],
    ];

    public function up(): void
    {
        $this->rename(false);
    }

    public function down(): void
    {
        $this->rename(true);
    }

    private function rename(bool $reverse): void
    {
        $source = $reverse ? 'users' : 'cat_usuarios';
        $target = $reverse ? 'cat_usuarios' : 'users';
        $this->assertSourceSchema($source, $target, $reverse);

        // Keep this in one ALTER. MariaDB rewrites generated expressions for
        // RENAME COLUMN; InnoDB requires INPLACE to rename a referenced column.
        $actions = [];
        foreach (self::COLUMNS as $old => [$new]) {
            if ($old !== $new) {
                [$from, $to] = $reverse ? [$new, $old] : [$old, $new];
                $actions[] = "RENAME COLUMN `{$from}` TO `{$to}`";
            }
        }
        $actions[] = "RENAME TO `{$target}`";
        $actions[] = 'ALGORITHM=INPLACE';

        if ($this->db->query("ALTER TABLE `{$source}` " . implode(",\n", $actions)) === false) {
            throw new RuntimeException("No se pudo renombrar {$source} a {$target}.");
        }
    }

    private function assertSourceSchema(string $source, string $target, bool $reverse): void
    {
        $server = $this->rows('SELECT DATABASE() AS db_name, VERSION() AS version, @@SESSION.foreign_key_checks AS fk_checks')[0];
        if ($server['db_name'] !== self::DATABASE
            || !preg_match('/^(\d+\.\d+\.\d+).*MariaDB/i', $server['version'], $version)
            || version_compare($version[1], '12.3.4', '<')
            || (int) $server['fk_checks'] !== 1) {
            throw new RuntimeException('Se requiere remote-check-web en MariaDB 12.3.4 o superior con claves foráneas activas.');
        }

        $tables = $this->rows(
            'SELECT TABLE_NAME, ENGINE, TABLE_COLLATION FROM information_schema.TABLES '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (?, ?)',
            [$source, $target]
        );
        if ($tables !== [['TABLE_NAME' => $source, 'ENGINE' => 'InnoDB', 'TABLE_COLLATION' => 'utf8mb4_general_ci']]) {
            throw new RuntimeException("Se esperaba la tabla InnoDB {$source} sin un objeto existente llamado {$target}.");
        }

        $columns = $this->rows(
            'SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, GENERATION_EXPRESSION '
            . 'FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
            [$source]
        );
        $columnName = static fn (string $old): string => $reverse ? self::COLUMNS[$old][0] : $old;
        $names = '`' . $columnName('cbennombre') . '`';
        $first = '`' . $columnName('cbenprimerapellido') . '`';
        $second = '`' . $columnName('cbensegundoapellido') . '`';
        $expressions = [
            'benenombre' => "if({$second} = _utf8mb4'',concat({$names},_utf8mb4' ',{$first}),concat({$names},_utf8mb4' ',{$first},_utf8mb4' ',{$second}))",
            'benapellidonom' => "if({$second} = _utf8mb4'',concat({$first},_utf8mb4' ',{$names}),concat({$first},_utf8mb4' ',{$second},_utf8mb4' ',{$names}))",
        ];
        $expectedColumns = [];
        foreach (self::COLUMNS as $old => [$new, $type, $nullable, $default, $extra]) {
            $expectedColumns[] = [
                'COLUMN_NAME' => $reverse ? $new : $old,
                'COLUMN_TYPE' => $type,
                'IS_NULLABLE' => $nullable,
                'COLUMN_DEFAULT' => $default,
                'EXTRA' => $extra,
                'GENERATION_EXPRESSION' => $expressions[$old] ?? null,
            ];
        }
        if ($columns !== $expectedColumns) {
            throw new RuntimeException("La definición de columnas o expresiones virtuales de {$source} no coincide con el esquema revisado.");
        }

        $indexRows = $this->rows(
            'SELECT INDEX_NAME, COLUMN_NAME, NON_UNIQUE, SUB_PART, INDEX_TYPE FROM information_schema.STATISTICS '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY INDEX_NAME, SEQ_IN_INDEX',
            [$source]
        );
        $indexes = [];
        foreach ($indexRows as $row) {
            if ($row['SUB_PART'] !== null || $row['INDEX_TYPE'] !== 'BTREE') {
                throw new RuntimeException("Tipo de índice inesperado en {$source}.");
            }
            $indexes[$row['INDEX_NAME']][] = [$row['COLUMN_NAME'], (int) $row['NON_UNIQUE']];
        }
        $expectedIndexes = [
            'PRIMARY' => [[$columnName('id_usuario'), 0]],
            'benapellidonom' => [[$columnName('benapellidonom'), 1]],
            'benenombre' => [[$columnName('benenombre'), 1]],
            'cbenprimerapellido' => [
                [$columnName('cbenprimerapellido'), 1],
                [$columnName('cbensegundoapellido'), 1],
                [$columnName('cbennombre'), 1],
            ],
        ];
        ksort($indexes);
        ksort($expectedIndexes);
        if ($indexes !== $expectedIndexes) {
            throw new RuntimeException("Los índices de {$source} no coinciden con el esquema revisado.");
        }

        $foreignKeys = $this->rows(
            'SELECT k.TABLE_SCHEMA, k.TABLE_NAME, k.CONSTRAINT_NAME, k.COLUMN_NAME, k.REFERENCED_COLUMN_NAME, '
            . 'r.UPDATE_RULE, r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k '
            . 'JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA '
            . 'AND r.TABLE_NAME = k.TABLE_NAME AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME '
            . 'WHERE (k.REFERENCED_TABLE_SCHEMA = DATABASE() AND k.REFERENCED_TABLE_NAME = ?) '
            . 'OR (k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = ? AND k.REFERENCED_TABLE_NAME IS NOT NULL) '
            . 'ORDER BY k.TABLE_NAME, k.CONSTRAINT_NAME, k.ORDINAL_POSITION',
            [$source, $source]
        );
        $expectedForeignKeys = [];
        foreach (self::FOREIGN_KEYS as [$table, $constraint, $column]) {
            $expectedForeignKeys[] = [
                'TABLE_SCHEMA' => self::DATABASE,
                'TABLE_NAME' => $table,
                'CONSTRAINT_NAME' => $constraint,
                'COLUMN_NAME' => $column,
                'REFERENCED_COLUMN_NAME' => $columnName('id_usuario'),
                'UPDATE_RULE' => 'RESTRICT',
                'DELETE_RULE' => 'RESTRICT',
            ];
        }
        if ($foreignKeys !== $expectedForeignKeys) {
            throw new RuntimeException("Las claves foráneas de {$source} no coinciden con el esquema revisado.");
        }
    }

    private function rows(string $sql, array $bindings = []): array
    {
        $result = $this->db->query($sql, $bindings);
        if ($result === false) {
            throw new RuntimeException('No se pudo consultar el esquema para validar la migración.');
        }

        return $result->getResultArray();
    }
}
