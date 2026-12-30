<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Migration;

use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/** The five tables of Db\Store. No column holds an address or the text of an answer. */
final class Version1000Date20261224000000 extends SimpleMigrationStep {
	/** Column => [type, options]; the first line of each table is its primary key. */
	private const TABLES = [
		'evorg_results' => [['user_id', 'addr'], [
			'user_id' => [Types::STRING, ['notnull' => true, 'length' => 64]],
			'addr' => [Types::STRING, ['notnull' => true, 'length' => 64]],
			'status' => [Types::STRING, ['notnull' => true, 'length' => 16]],
			'action' => [Types::STRING, ['notnull' => false, 'length' => 32]],
			'reason' => [Types::STRING, ['notnull' => false, 'length' => 64]],
			'checked_at' => [Types::BIGINT, ['notnull' => true]],
		]],
		'evorg_runs' => [['id'], [
			'id' => [Types::STRING, ['notnull' => true, 'length' => 32]],
			'user_id' => [Types::STRING, ['notnull' => true, 'length' => 64]],
			'kind' => [Types::STRING, ['notnull' => true, 'length' => 16]],
			'region' => [Types::STRING, ['notnull' => true, 'length' => 8]],
			'job_id' => [Types::STRING, ['notnull' => false, 'length' => 32]],
			'state' => [Types::STRING, ['notnull' => true, 'length' => 16]],
			'error' => [Types::STRING, ['notnull' => false, 'length' => 64]],
			'credits' => [Types::BIGINT, ['notnull' => true, 'default' => 0]],
			'reserved' => [Types::SMALLINT, ['notnull' => true, 'default' => 0]],
			'collected' => [Types::SMALLINT, ['notnull' => true, 'default' => 0]],
			'created_at' => [Types::BIGINT, ['notnull' => true]],
		]],
		'evorg_spend' => [['who', 'day'], [
			'who' => [Types::STRING, ['notnull' => true, 'length' => 80]],
			'day' => [Types::STRING, ['notnull' => true, 'length' => 10]],
			'credits' => [Types::BIGINT, ['notnull' => true, 'default' => 0]],
		]],
		'evorg_forms' => [['form_id'], [
			'form_id' => [Types::BIGINT, ['notnull' => true]],
			'question_id' => [Types::BIGINT, ['notnull' => true]],
			'user_id' => [Types::STRING, ['notnull' => true, 'length' => 64]],
			'day_limit' => [Types::BIGINT, ['notnull' => true]],
		]],
		'evorg_answers' => [['answer_id'], [
			'answer_id' => [Types::BIGINT, ['notnull' => true]],
			'form_id' => [Types::BIGINT, ['notnull' => true]],
			'submission_id' => [Types::BIGINT, ['notnull' => true]],
			'state' => [Types::STRING, ['notnull' => true, 'length' => 16]],
			'status' => [Types::STRING, ['notnull' => false, 'length' => 16]],
			'action' => [Types::STRING, ['notnull' => false, 'length' => 32]],
			'reason' => [Types::STRING, ['notnull' => false, 'length' => 64]],
			'tries' => [Types::SMALLINT, ['notnull' => true, 'default' => 0]],
			'checked_at' => [Types::BIGINT, ['notnull' => true]],
		]],
	];
	private const INDEXES = ['evorg_runs' => 'user_id', 'evorg_answers' => 'form_id'];

	public function changeSchema(IOutput $output, \Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		foreach (self::TABLES as $name => [$key, $columns]) {
			if ($schema->hasTable($name)) {
				continue;
			}
			$table = $schema->createTable($name);
			foreach ($columns as $column => [$type, $settings]) {
				$table->addColumn($column, $type, $settings);
			}
			$table->setPrimaryKey($key);
			if (isset(self::INDEXES[$name])) {
				$table->addIndex([self::INDEXES[$name]], $name . '_ix');
			}
		}
		return $schema;
	}
}
