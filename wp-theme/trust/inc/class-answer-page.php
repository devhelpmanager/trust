<?php
/**
 * Страница ответа на вопрос (ТЗ, раздел 6.2; макет seo-vopros/otvet.html) и письмо спросившему,
 * когда ответ опубликован (ТЗ, раздел 12: один раз, отметка в поле «Ссылка на ответ отправлена»).
 *
 * @package Trust
 */

namespace Trust;

defined( 'ABSPATH' ) || exit;

/**
 * Данные шаблона single-question.php и письмо со ссылкой на ответ.
 */
final class Answer_Page {

	/**
	 * Статей по теме сбоку.
	 */
	public const RELATED = 4;

	/**
	 * «Другие ответы» под ответом.
	 */
	public const OTHERS = 3;

	/**
	 * Поле с отметкой об отправке письма.
	 */
	public const SENT = 'trust_answer_sent_at';

	/**
	 * Метка «письмо отправляется» — от двойной отправки (сохранение из редактора блоков идёт двумя
	 * запросами: запись, затем поля).
	 */
	private const LOCK = '_trust_answer_mail_lock';

	/**
	 * Тексты письма по умолчанию; {name}, {question}, {link}, {brand} — подстановки.
	 */
	public const MAIL_SUBJECT = 'Ответ на ваш вопрос — {brand}';
	public const MAIL_TEXT    = "Здравствуйте, {name}!\n\nСпециалист {brand} ответил на ваш вопрос «{question}». Ответ опубликован на сайте:\n{link}\n\nСпасибо за вопрос!\n{brand}";

	/**
	 * Регистрирует хуки.
	 */
	public static function register(): void {
		add_action( 'wp_after_insert_post', array( self::class, 'after_save' ), 20, 2 );
		add_filter( 'acf/update_value/key=' . Fields::key( 'question', self::SENT ), array( self::class, 'keep_sent' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Стили: тёмная карточка вопроса — общая карточка первых экранов (trust-hero), страница ответа
	 * (trust-answer) и карточки «Других ответов» (просмотр картинок на весь экран подключают сами
	 * картинки, Content::zoom()).
	 */
	public static function enqueue(): void {
		if ( ! is_singular( 'question' ) ) {
			return;
		}
		wp_enqueue_style( 'trust-hero' );
		wp_enqueue_style( 'trust-answer', Assets::url( 'assets/css/answer.css' ), array( 'trust-main', 'trust-content' ), Assets::version( 'assets/css/answer.css' ) );
		// Карточки «Других ответов» — из блока «Ответы SEO-специалистов»: его стили.
		$list = \WP_Block_Type_Registry::get_instance()->get_registered( 'trust/answers-list' );
		foreach ( $list ? $list->style_handles : array() as $handle ) {
			wp_enqueue_style( $handle );
		}
	}

	/**
	 * Дата вопроса (Y-m-d): поле «Дата вопроса», иначе дата публикации.
	 *
	 * @param int $id Вопрос.
	 */
	public static function asked( int $id ): string {
		$date = (string) get_post_meta( $id, 'trust_asked_at', true );
		if ( preg_match( '/^(\d{4})-?(\d{2})-?(\d{2})$/', $date, $m ) ) {
			return $m[1] . '-' . $m[2] . '-' . $m[3];
		}
		return (string) get_the_date( 'Y-m-d', $id );
	}

	/**
	 * Текст вопроса абзацами (как написал читатель — без разметки).
	 *
	 * @param int $id Вопрос.
	 * @return string[]
	 */
	public static function question( int $id ): array {
		$text = trim( wp_strip_all_tags( (string) get_post_meta( $id, 'trust_question', true ) ) );
		return array_values( array_filter( array_map( 'trim', (array) preg_split( '/\R\s*\R/u', $text ) ), 'strlen' ) );
	}

	/**
	 * Специалист из поля «Отвечает»: имя, должность и стаж, фото или инициалы, ссылка на страницу.
	 *
	 * @param int $id Вопрос.
	 * @return array{id: int, name: string, about: string, photo: int, initials: string, url: string}|null
	 */
	public static function expert( int $id ): ?array {
		$member = (int) get_post_meta( $id, 'trust_expert', true );
		if ( ! $member || 'publish' !== get_post_status( $member ) ) {
			return null;
		}
		$name = get_the_title( $member );
		return array(
			'id'       => $member,
			'name'     => $name,
			'about'    => implode( ' · ', array_filter( array( trim( (string) get_post_meta( $member, 'trust_position', true ) ), Team::experience_line( $member ) ) ) ),
			'photo'    => (int) get_post_thumbnail_id( $member ),
			'initials' => Answers_List::initials( $name ),
			'url'      => is_post_publicly_viewable( $member ) ? (string) get_permalink( $member ) : '',
		);
	}

	/**
	 * «Статьи по теме из блога»: выбранные в поле, иначе статьи с общими тегами (сначала те, где
	 * общих тегов больше, затем новые).
	 *
	 * @param \WP_Post $question Вопрос.
	 * @param int      $count    Сколько.
	 * @return \WP_Post[]
	 */
	public static function related( \WP_Post $question, int $count = self::RELATED ): array {
		$chosen = array_filter( array_map( 'intval', (array) get_post_meta( $question->ID, 'trust_related_posts', true ) ) );
		if ( $chosen ) {
			$posts = get_posts(
				array(
					'post_type'      => 'post',
					'post_status'    => 'publish',
					'post__in'       => $chosen,
					'orderby'        => 'post__in',
					'posts_per_page' => $count,
					'has_password'   => false,
				)
			);
			if ( $posts ) {
				return $posts;
			}
		}

		$tags = wp_get_post_terms( $question->ID, 'post_tag', array( 'fields' => 'ids' ) );
		if ( is_wp_error( $tags ) || ! $tags ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'tag__in'        => $tags,
				'posts_per_page' => 40,
				'has_password'   => false,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		// Индекс — порядок по дате: при равном числе общих тегов выше новая статья.
		$shared = array();
		foreach ( $posts as $i => $post ) {
			$own          = wp_get_post_terms( $post->ID, 'post_tag', array( 'fields' => 'ids' ) );
			$shared[ $i ] = is_wp_error( $own ) ? 0 : count( array_intersect( $tags, $own ) );
		}
		uksort(
			$posts,
			static fn( int $a, int $b ): int => $shared[ $a ] === $shared[ $b ] ? $a <=> $b : $shared[ $b ] <=> $shared[ $a ]
		);
		return array_slice( array_values( $posts ), 0, $count );
	}

	/**
	 * «Другие ответы»: сначала ответы на близкие вопросы (больше общих тегов и тем, затем новые),
	 * не хватает — последние опубликованные. Текущий не повторяется.
	 *
	 * @param int $id    Текущий вопрос.
	 * @param int $count Сколько.
	 * @return int[]
	 */
	public static function others( int $id, int $count = self::OTHERS ): array {
		$base  = array(
			'post_type'      => 'question',
			'post_status'    => 'publish',
			'post__not_in'   => array( $id ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- одна запись.
			'has_password'   => false,
			'fields'         => 'ids',
			'orderby'        => array(
				'date' => 'DESC',
				'ID'   => 'DESC',
			),
			'posts_per_page' => 40,
		);
		$terms = array();
		foreach ( array( 'post_tag', 'question_topic' ) as $taxonomy ) {
			$ids = wp_get_post_terms( $id, $taxonomy, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $ids ) && $ids ) {
				$terms[ $taxonomy ] = array_map( 'intval', $ids );
			}
		}

		$found = array();
		if ( $terms ) {
			$query = array( 'relation' => 'OR' );
			foreach ( $terms as $taxonomy => $ids ) {
				$query[] = array(
					'taxonomy' => $taxonomy,
					'terms'    => $ids,
				);
			}
			$close  = array_map( 'intval', get_posts( $base + array( 'tax_query' => $query ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- до 40 записей по терминам вопроса.
			$shared = array();
			foreach ( $close as $i => $other ) {
				$shared[ $i ] = 0;
				foreach ( $terms as $taxonomy => $ids ) {
					$own           = wp_get_post_terms( $other, $taxonomy, array( 'fields' => 'ids' ) );
					$shared[ $i ] += is_wp_error( $own ) ? 0 : count( array_intersect( $ids, $own ) );
				}
			}
			// Индекс — порядок по дате: при равном числе общих терминов выше новый ответ.
			uksort(
				$close,
				static fn( int $a, int $b ): int => $shared[ $a ] === $shared[ $b ] ? $a <=> $b : $shared[ $b ] <=> $shared[ $a ]
			);
			$found = array_slice( array_values( $close ), 0, $count );
		}

		if ( count( $found ) < $count ) {
			$base['post__not_in']   = array_merge( array( $id ), $found ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- несколько записей.
			$base['posts_per_page'] = $count - count( $found );
			$found                  = array_merge( $found, array_map( 'intval', get_posts( $base ) ) );
		}
		return $found;
	}

	/**
	 * Текст ответа без разметки (для микроразметки).
	 *
	 * @param \WP_Post $question Вопрос.
	 */
	public static function answer_text( \WP_Post $question ): string {
		$html = (string) preg_replace( '/<!--.*?-->/s', ' ', $question->post_content );
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	/**
	 * Поле «Ссылка на ответ отправлена» заполняет только тема: значение из формы (поле только для
	 * чтения, но приходит вместе с остальными) не затирает отметку.
	 *
	 * @param mixed      $value   Значение из формы.
	 * @param int|string $post_id Запись.
	 * @return mixed
	 */
	public static function keep_sent( $value, $post_id ) {
		return is_numeric( $post_id ) ? (string) get_post_meta( (int) $post_id, self::SENT, true ) : $value;
	}

	/**
	 * После сохранения вопроса (в том числе публикации по расписанию): ответ опубликован —
	 * письмо спросившему.
	 *
	 * @param int      $post_id Запись.
	 * @param \WP_Post $post    Запись.
	 */
	public static function after_save( int $post_id, $post ): void {
		if ( $post instanceof \WP_Post && 'question' === $post->post_type && 'publish' === $post->post_status ) {
			self::maybe_mail( $post_id );
		}
	}

	/**
	 * Письмо спросившему — один раз: есть email, ответ опубликован и не пустой, письма ещё не было.
	 *
	 * @param int $post_id Вопрос.
	 * @return bool Письмо отправлено сейчас.
	 */
	public static function maybe_mail( int $post_id ): bool {
		$post = get_post( $post_id );
		if ( ! $post || 'question' !== $post->post_type || 'publish' !== $post->post_status ) {
			return false;
		}
		if ( '' !== trim( (string) get_post_meta( $post_id, self::SENT, true ) ) ) {
			return false;
		}
		$email = is_email( trim( (string) get_post_meta( $post_id, 'trust_asker_email', true ) ) );
		if ( ! $email || '' === self::answer_text( $post ) ) {
			return false;
		}
		// Только один запрос отправляет письмо (метка добавляется, только если её нет).
		if ( ! add_post_meta( $post_id, self::LOCK, time(), true ) ) {
			return false;
		}

		$ok = self::mail( $post, $email );
		if ( ! $ok ) {
			// Не ушло — метку снимаем: письмо уйдёт при следующем сохранении ответа.
			delete_post_meta( $post_id, self::LOCK );
			return false;
		}
		update_post_meta( $post_id, self::SENT, wp_date( 'd.m.Y H:i' ) );
		update_post_meta( $post_id, '_' . self::SENT, Fields::key( 'question', self::SENT ) );
		return true;
	}

	/**
	 * Тема и текст письма с подстановками.
	 *
	 * @param \WP_Post $post Вопрос.
	 * @return array{subject: string, body: string}
	 */
	public static function mail_text( \WP_Post $post ): array {
		$name    = trim( (string) get_post_meta( $post->ID, 'trust_asker', true ) );
		$replace = array(
			'{name}'     => '' !== $name ? $name : __( 'читатель', 'trust' ),
			'{question}' => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
			'{link}'     => (string) get_permalink( $post ),
			'{brand}'    => Settings::brand(),
		);
		$subject = trim( (string) Settings::get( 'answer_mail_subject', '' ) );
		$body    = trim( (string) Settings::get( 'answer_mail_text', '' ) );
		$subject = strtr( '' !== $subject ? $subject : self::MAIL_SUBJECT, $replace );
		$body    = strtr( '' !== $body ? $body : self::MAIL_TEXT, $replace );
		// Без ссылки письмо бессмысленно: {link} убрали из текста — ссылка в конце.
		if ( ! str_contains( $body, $replace['{link}'] ) ) {
			$body .= "\n\n" . $replace['{link}'];
		}
		return array(
			'subject' => str_replace( array( "\r", "\n" ), ' ', $subject ),
			'body'    => $body,
		);
	}

	/**
	 * Отправка письма (простой текст, от имени бренда; ответ на письмо — на email компании).
	 *
	 * @param \WP_Post $post  Вопрос.
	 * @param string   $email Адрес спросившего.
	 */
	private static function mail( \WP_Post $post, string $email ): bool {
		$text    = self::mail_text( $post );
		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
		$company = Contacts::main_email();
		if ( $company ) {
			$headers[] = 'Reply-To: ' . $company['email'];
		}

		/**
		 * Письмо спросившему перед отправкой.
		 *
		 * @param array    $mail Получатель (to), тема (subject), текст (body), заголовки (headers).
		 * @param \WP_Post $post Вопрос.
		 */
		$mail = (array) apply_filters(
			'trust_answer_email',
			array(
				'to'      => $email,
				'subject' => $text['subject'],
				'body'    => $text['body'],
				'headers' => $headers,
			),
			$post
		);

		$from = static fn(): string => Settings::brand();
		add_filter( 'wp_mail_from_name', $from );
		$ok   = wp_mail( $mail['to'], $mail['subject'], $mail['body'], $mail['headers'] );
		remove_filter( 'wp_mail_from_name', $from );
		return (bool) $ok;
	}
}
