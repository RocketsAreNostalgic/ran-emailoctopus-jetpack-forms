<?php
/**
 * In-memory options table used by the write-lock tests.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

/**
 * Answers the mutex's direct option-table queries without a database.
 */
final class RAN_EmailOctopus_Jetpack_Forms_Options_Table_Double extends wpdb {
	/** @var string */
	public $options = 'wp_options';

	/** @var array<string,array{option_value:string,autoload:string}> */
	public $rows = array();

	/** @var array<int,array{0:string,1:array<int,string>}> Queries run so far, with their arguments. */
	public $recorded = array();

	/** @var bool */
	public $fail_compare_and_swap = false;

	/** @var string */
	public $insert_payload_override = '';

	/** @var string */
	public $compare_and_swap_payload_override = '';

	/** @return void */
	public function __construct() {}

	/**
	 * @param string $query Query template.
	 * @param mixed  ...$args Query arguments.
	 * @return string Query and arguments as JSON.
	 */
	public function prepare( $query, ...$args ) {
		return (string) wp_json_encode( array( $query, $args ) );
	}

	/**
	 * @param string $query Prepared query.
	 * @return int
	 */
	public function query( $query ) {
		list( $sql, $args ) = $this->record( $query );

		if ( 0 === strpos( $sql, 'INSERT IGNORE' ) ) {
			if ( isset( $this->rows[ $args[0] ] ) ) {
				return 0;
			}

			$this->rows[ $args[0] ] = array(
				'option_value' => '' === $this->insert_payload_override ? $args[1] : $this->insert_payload_override,
				'autoload'     => $args[2],
			);
			return 1;
		}

		if ( 0 === strpos( $sql, 'UPDATE' ) ) {
			if ( $this->fail_compare_and_swap || ! isset( $this->rows[ $args[2] ] ) || $args[3] !== $this->rows[ $args[2] ]['option_value'] ) {
				return 0;
			}

			$this->rows[ $args[2] ] = array(
				'option_value' => '' === $this->compare_and_swap_payload_override ? $args[0] : $this->compare_and_swap_payload_override,
				'autoload'     => $args[1],
			);
			return 1;
		}

		if ( 0 === strpos( $sql, 'DELETE' ) ) {
			if ( ! isset( $this->rows[ $args[0] ] ) || $args[1] !== $this->rows[ $args[0] ]['option_value'] ) {
				return 0;
			}

			unset( $this->rows[ $args[0] ] );
			return 1;
		}

		return 0;
	}

	/**
	 * @param string|null $query Prepared query.
	 * @param int         $x     Column offset.
	 * @param int         $y     Row offset.
	 * @return string|null
	 */
	public function get_var( $query = null, $x = 0, $y = 0 ) {
		$args = $this->record( (string) $query )[1];

		return $this->rows[ $args[0] ]['option_value'] ?? null;
	}

	/**
	 * Decode a prepared query and add it to the record.
	 *
	 * @param string $query Prepared query.
	 * @return array{0:string,1:array<int,string>}
	 */
	private function record( $query ) {
		$decoded          = json_decode( $query, true );
		$this->recorded[] = $decoded;

		return $decoded;
	}
}
