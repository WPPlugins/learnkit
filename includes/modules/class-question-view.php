<?php
/**
 * QuestionView — what a student may receive about a quiz question.
 *
 * Allow-lists, not deny-lists: a student-facing question or answer row is built from the fields named
 * here and nothing else, so grading data stored in the question (correct flags, accepted answers,
 * correct positions, matching pairs, hotspot regions, explanations, correct_answer) can never reach a
 * student before the attempt is submitted, or afterwards while the quiz's "Allow review" setting is off.
 * Course managers keep the full question rows (QuizManager::get_questions()).
 *
 * Stored grading data per type (learnkit_questions.choices JSON, see QuestionBank):
 *   mcq, true_false, multiple_select, image_choice  [{ text, image?, correct|is_correct }]
 *   fill_blank, short_answer                         [{ answer }] (one per blank)
 *   ordering                                         [{ text, correct_position }]
 *   matching                                         [{ prompt, match }]
 *   hotspot                                          { image, regions: [{ x, y, w, h }] }
 *   essay and unknown types                          (nothing a student needs)
 * plus the question columns correct_answer and explanation.
 *
 * @package LearnKit\Modules
 */

namespace LearnKit\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class QuestionView {

	/** Choice-list types: each choice may show its text and image. */
	const CHOICE_TYPES = [ 'mcq', 'true_false', 'multiple_select', 'image_choice' ];

	/** Typed-answer types: the student only learns how many blanks there are. */
	const BLANK_TYPES = [ 'fill_blank', 'short_answer' ];

	/**
	 * A question as a student receives it before submitting: id, type, question text, points, hint,
	 * required flag and the allow-listed choices.
	 *
	 * @param object|array $question Question row (QuizManager::get_questions() or learnkit_questions).
	 * @return array
	 */
	public static function for_student( $question ): array {
		$q = (object) $question;
		return [
			'id'            => (int) ( $q->id ?? 0 ),
			'type'          => (string) ( $q->type ?? '' ),
			'question_text' => (string) ( $q->question_text ?? '' ),
			'points'        => (float) ( $q->quiz_points ?? $q->points ?? 0 ),
			'hint'          => (string) ( $q->hint ?? '' ),
			'is_required'   => (int) ( $q->is_required ?? 0 ),
			'choices_data'  => self::choices_for_student( (string) ( $q->type ?? '' ), self::decoded_choices( $q ) ),
		];
	}

	/**
	 * The choices of one question type, as a student may see them.
	 *
	 * @param string $type    Question type.
	 * @param mixed  $choices Decoded choices.
	 * @return array
	 */
	public static function choices_for_student( string $type, $choices ): array {
		$choices = is_array( $choices ) ? $choices : [];

		if ( in_array( $type, self::CHOICE_TYPES, true ) ) {
			$out = [];
			foreach ( $choices as $choice ) {
				if ( ! is_array( $choice ) ) {
					continue;
				}
				$item = [ 'text' => is_scalar( $choice['text'] ?? '' ) ? (string) ( $choice['text'] ?? '' ) : '' ];
				if ( isset( $choice['image'] ) && is_string( $choice['image'] ) && '' !== $choice['image'] ) {
					$item['image'] = $choice['image'];
				}
				$out[] = $item;
			}
			return $out;
		}

		if ( in_array( $type, self::BLANK_TYPES, true ) ) {
			// One empty entry per blank (the player renders one input per entry).
			return array_fill( 0, count( array_filter( $choices, 'is_array' ) ), [] );
		}

		if ( 'ordering' === $type ) {
			// The items to order, in a neutral (alphabetical) order, never the stored correct order.
			$texts = [];
			foreach ( $choices as $choice ) {
				if ( is_array( $choice ) && isset( $choice['text'] ) && is_scalar( $choice['text'] ) ) {
					$texts[] = (string) $choice['text'];
				}
			}
			sort( $texts, SORT_NATURAL | SORT_FLAG_CASE );
			return array_map( static fn( $t ) => [ 'text' => $t ], $texts );
		}

		if ( 'matching' === $type ) {
			// Prompts in their order; the answers to match, in a neutral (alphabetical) order, never paired.
			$prompts = [];
			$matches = [];
			foreach ( $choices as $choice ) {
				if ( ! is_array( $choice ) ) {
					continue;
				}
				if ( isset( $choice['prompt'] ) && is_scalar( $choice['prompt'] ) ) {
					$prompts[] = (string) $choice['prompt'];
				}
				if ( isset( $choice['match'] ) && is_scalar( $choice['match'] ) ) {
					$matches[] = (string) $choice['match'];
				}
			}
			sort( $matches, SORT_NATURAL | SORT_FLAG_CASE );
			return [ 'prompts' => $prompts, 'matches' => $matches ];
		}

		if ( 'hotspot' === $type ) {
			// The image only, never the regions, shapes or coordinates that define the answer.
			$image = isset( $choices['image'] ) && is_string( $choices['image'] ) ? $choices['image'] : '';
			return '' !== $image ? [ 'image' => $image ] : [];
		}

		// essay and any unknown type: nothing.
		return [];
	}

	/**
	 * An answer row of a submitted attempt, as its student sees it (QuizAttempt::get_result()).
	 *
	 * Review off: the question, the student's own answer and the points it earned; the choices
	 * allow-listed as before submitting. Review on (the quiz's "Allow review" setting, after a graded
	 * attempt): also the answer key (full choices) and the explanation, as the result page shows them.
	 *
	 * @param object $answer Row of QuizAttempt::get_answers() with choices_data / student_answer decoded.
	 * @param bool   $review Whether the student may review the answer key.
	 * @return object
	 */
	public static function answer_for_student( $answer, bool $review ): object {
		$a       = (object) $answer;
		$type    = (string) ( $a->type ?? '' );
		$choices = $review ? self::decoded_choices( $a ) : self::choices_for_student( $type, self::decoded_choices( $a ) );
		$out     = [
			'id'               => (int) ( $a->id ?? 0 ),
			'attempt_id'       => (int) ( $a->attempt_id ?? 0 ),
			'question_id'      => (int) ( $a->question_id ?? 0 ),
			'question_text'    => (string) ( $a->question_text ?? '' ),
			'type'             => $type,
			'points'           => $a->points ?? 0,
			'points_earned'    => $a->points_earned ?? null,
			'is_correct'       => $a->is_correct ?? null,
			'answer'           => $a->answer ?? null,
			'student_answer'   => $a->student_answer ?? null,
			'instructor_notes' => (string) ( $a->instructor_notes ?? '' ),
			'choices_data'     => $choices,
			'choices'          => wp_json_encode( $choices ),
			'explanation'      => $review ? (string) ( $a->explanation ?? '' ) : '',
		];
		return (object) $out;
	}

	/**
	 * Decoded choices of a row: choices_data when set, else the choices JSON.
	 *
	 * @param object $row Row.
	 * @return array
	 */
	private static function decoded_choices( $row ): array {
		if ( isset( $row->choices_data ) && is_array( $row->choices_data ) ) {
			return $row->choices_data;
		}
		$decoded = ! empty( $row->choices ) && is_string( $row->choices ) ? json_decode( $row->choices, true ) : [];
		return is_array( $decoded ) ? $decoded : [];
	}
}
