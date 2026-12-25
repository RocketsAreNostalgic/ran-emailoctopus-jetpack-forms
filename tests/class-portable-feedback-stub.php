<?php
/**
 * Jetpack Feedback contract used by portable integration tests.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

namespace Automattic\Jetpack\Forms\ContactForm; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedNamespaceFound -- Stands in for Jetpack's own class.

if ( ! class_exists( Feedback::class ) ) {
	/**
	 * Minimal Jetpack 15.5 Feedback contract used by integration tests.
	 */
	final class Feedback {
		/**
		 * Authoritative form IDs keyed by feedback post ID.
		 *
		 * @var array<int,int>
		 */
		public static $form_ids = array();

		/**
		 * Submitted field types keyed by feedback post ID, then by submitted key.
		 *
		 * @var array<int,array<string,string>>
		 */
		public static $field_types = array();

		/**
		 * Feedback post ID.
		 *
		 * @var int
		 */
		private $post_id;

		/**
		 * @param int $post_id Feedback post ID.
		 */
		private function __construct( $post_id ) {
			$this->post_id = $post_id;
		}

		/**
		 * @param int $post_id Feedback post ID.
		 * @return self
		 */
		public static function get( $post_id ) {
			return new self( (int) $post_id );
		}

		/**
		 * @return int
		 */
		public function get_form_id() {
			return (int) ( self::$form_ids[ $this->post_id ] ?? 0 );
		}

		/**
		 * @return array<int,object>
		 */
		public function get_fields() {
			$fields = array();

			foreach ( self::$field_types[ $this->post_id ] ?? array() as $key => $type ) {
				$fields[] = new class( $key, $type ) {
					/**
					 * Submitted key.
					 *
					 * @var string
					 */
					private $key;

					/**
					 * Field type.
					 *
					 * @var string
					 */
					private $type;

					/**
					 * @param string $key  Submitted key.
					 * @param string $type Field type.
					 */
					public function __construct( $key, $type ) {
						$this->key  = $key;
						$this->type = $type;
					}

					/**
					 * @return string
					 */
					public function get_key() {
						return $this->key;
					}

					/**
					 * @return string
					 */
					public function get_type() {
						return $this->type;
					}
				};
			}

			return $fields;
		}
	}
}
