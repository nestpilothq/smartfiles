<?php
/**
 * NestPilotHq SmartFiles – File Manager
 *
 * @package   SmartFiles
 * @author    NestPilotHq <hello@nestpilothq.com>
 * @copyright 2025 NestPilotHq
 * @license   GPL-2.0+
 * @link      https://nestpilothq.com/plugins/smartfiles
 */

/**
 * AI Assistant — handles AI-powered file management prompts.
 *
 * @package SmartFiles
 */

namespace SmartFiles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides AI-powered file management assistance via the Anthropic API.
 */
class AIAssistant {

	/**
	 * Check whether the AI Assistant feature is enabled and configured.
	 *
	 * Returns true only when the toggle option is on AND a non-empty API key
	 * has been saved in plugin settings.
	 *
	 * @return bool
	 */
	public static function is_enabled(): bool {
		return get_option( 'smartfiles_enable_ai', false )
			&& ! empty( get_option( 'smartfiles_ai_api_key' ) );
	}

	/**
	 * Send a user prompt to the Anthropic API and return the parsed result.
	 *
	 * Validates that the feature is enabled, sanitizes and length-checks the
	 * prompt, builds a system message from the supplied context, and makes an
	 * HTTP request to the Anthropic Messages API. The response is parsed as
	 * JSON when possible and logged via the audit log.
	 *
	 * @param string $user_prompt The raw prompt entered by the user.
	 * @param array  $context {
	 *     Contextual information about the current file manager state.
	 *
	 *     @type string $current_path  The directory the user is currently viewing.
	 *     @type int    $total_items   Total number of items in the current directory.
	 *     @type int    $selected_count Number of items currently selected.
	 *     @type array  $file_list     List of file/folder names in the current directory.
	 * }
	 *
	 * @return array Parsed AI response containing message, actions, and optional clarification fields.
	 *
	 * @throws \Exception When the feature is disabled, prompt validation fails, or the API request errors.
	 */
	public static function handle_prompt( string $user_prompt, array $context ): array {
		if ( ! self::is_enabled() ) {
			throw new \Exception( 'AI Assistant is not enabled', 403 );
		}

		$api_key = get_option( 'smartfiles_ai_api_key' );

		$user_prompt = sanitize_textarea_field( $user_prompt );

		if ( strlen( $user_prompt ) > 1000 ) {
			throw new \Exception( 'Prompt too long (max 1000 characters)', 400 );
		}

		if ( strlen( $user_prompt ) < 3 ) {
			throw new \Exception( 'Prompt too short', 400 );
		}

		$system_prompt = self::build_system_prompt( $context );

		$response = wp_remote_post(
			'https://api.anthropic.com/v1/messages',
			array(
				'timeout' => 30,
				'headers' => array(
					'x-api-key'         => $api_key,
					'anthropic-version' => '2023-06-01',
					'content-type'      => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'model'      => 'claude-sonnet-4-20250514',
						'max_tokens' => 500,
						'system'     => $system_prompt,
						'messages'   => array(
							array(
								'role'    => 'user',
								'content' => $user_prompt,
							),
						),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new \Exception( 'API request failed: ' . $response->get_error_message(), 500 );
		}

		$status_code = wp_remote_retrieve_response_code( $response );

		if ( 401 === $status_code ) {
			throw new \Exception( 'Invalid API key', 401 );
		}

		if ( 429 === $status_code ) {
			throw new \Exception( 'Rate limit exceeded. Please try again later.', 429 );
		}

		if ( 200 !== $status_code ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new \Exception( 'API returned an unexpected status: ' . $status_code, $status_code );
		}

		$body    = wp_remote_retrieve_body( $response );
		$decoded = json_decode( $body, true );

		if ( empty( $decoded['content'][0]['text'] ) ) {
			throw new \Exception( 'Invalid response from AI API', 500 );
		}

		$text   = $decoded['content'][0]['text'];
		$result = json_decode( $text, true );

		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $result ) ) {
			$result = array(
				'message'                => $text,
				'actions'                => array(),
				'clarification_needed'   => false,
				'clarification_question' => '',
			);
		}

		Logger::log(
			'ai_prompt',
			$context['current_path'],
			array(
				'prompt_length' => strlen( $user_prompt ),
				'actions_count' => isset( $result['actions'] ) ? count( $result['actions'] ) : 0,
			)
		);

		return $result;
	}

	/**
	 * Build the system prompt string from the current file manager context.
	 *
	 * @param array $context Contextual data including current_path, total_items, selected_count, and file_list.
	 *
	 * @return string The fully assembled system prompt.
	 */
	private static function build_system_prompt( array $context ): string {
		$current_path   = isset( $context['current_path'] ) ? $context['current_path'] : '/';
		$total_items    = isset( $context['total_items'] ) ? absint( $context['total_items'] ) : 0;
		$selected_count = isset( $context['selected_count'] ) ? absint( $context['selected_count'] ) : 0;
		$file_list      = isset( $context['file_list'] ) ? $context['file_list'] : array();

		$file_list_str = ! empty( $file_list ) ? implode( ', ', array_map( 'sanitize_file_name', $file_list ) ) : 'none';

		return 'You are SmartFiles AI Assistant, a helpful file management assistant inside a WordPress plugin. '
			. 'You help users organize, navigate, and manage their files efficiently.' . "\n\n"
			. 'Current context:' . "\n"
			. '- Current path: ' . $current_path . "\n"
			. '- Total items in directory: ' . $total_items . "\n"
			. '- Selected items: ' . $selected_count . "\n"
			. '- Files/folders: ' . $file_list_str . "\n\n"
			. 'You MUST respond with valid JSON only, using this exact structure:' . "\n"
			. '{"message": "your explanation", "actions": [{"type": "action_type", "label": "button label", "params": {}}], '
			. '"clarification_needed": false, "clarification_question": ""}' . "\n\n"
			. 'Allowed action types: navigate, create_directory, rename, delete, compress, search, upload, move, copy.' . "\n\n"
			. 'Rules:' . "\n"
			. '- Never suggest deleting files unless the user explicitly asks for deletion.' . "\n"
			. '- Always explain your reasoning before listing actions.' . "\n"
			. '- Maximum 3 actions per response.' . "\n"
			. '- Keep the message field under 150 words.';
	}
}
