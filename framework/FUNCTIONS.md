# The functions this app may use

`npm run check` reads these tables and fails if the app uses anything that is not in them. They hold the part of WordPress that a small app needs, and one way to do each thing.

If something is missing, first look for another way with what is here. If there is none, ask the person. With their yes, add a row under [Added for this app](#added-for-this-app).

## Functions

### Data

Everything the app stores is a post type, its meta, a taxonomy, an option or a user.

| Function | Use |
| --- | --- |
| `register_post_type( $name, $args )` | Declare a kind of content, on `init` |
| `register_post_meta( $type, $key, $args )` | Declare a field, with `type`, `single` and `sanitize_callback` |
| `register_taxonomy( $name, $type, $args )` | Declare a way to group content |
| `flush_rewrite_rules()` | Make new addresses work. Only on activation. |
| `register_activation_hook( __FILE__, $callback )` | Run once when the app is switched on |
| `register_deactivation_hook( __FILE__, $callback )` | Run once when the app is switched off |
| `get_posts( $args )` | Find entries. Always set `numberposts`. |
| `get_post( $id )` | Read one entry |
| `get_post_type( $post )` | Check what an entry is, before using an ID from outside |
| `get_post_status( $post )` | Check if an entry is published |
| `get_post_meta( $id, $key, true )` | Read a field |
| `update_post_meta( $id, $key, $value )` | Save a field. Text goes through `wp_slash()` first. |
| `delete_post_meta( $id, $key )` | Delete a field |
| `wp_insert_post( $data, true )` | Add an entry. The data goes through `wp_slash()` first. |
| `wp_update_post( $data, true )` | Change an entry. The data goes through `wp_slash()` first. |
| `wp_trash_post( $id )` | Remove an entry so that it can come back |
| `get_terms( $args )` | List the terms of a taxonomy |
| `get_the_terms( $post, $taxonomy )` | Read the terms of an entry |
| `wp_set_object_terms( $id, $terms, $taxonomy )` | Set the terms of an entry |
| `get_term_link( $term )` | The address of a term |
| `get_option( $name, $default )` | Read a setting |
| `update_option( $name, $value )` | Save a setting |
| `delete_option( $name )` | Delete a setting |
| `get_transient( $name )` | Read a value kept for a while |
| `set_transient( $name, $value, $seconds )` | Keep a value for a while |
| `delete_transient( $name )` | Forget it |

### People and permissions

| Function | Use |
| --- | --- |
| `current_user_can( $capability, $id )` | Check a permission before every action that is not for everyone |
| `is_user_logged_in()` | Is someone signed in? |
| `get_current_user_id()` | Who is signed in |
| `get_userdata( $id )` | Read a user |
| `get_user_meta( $id, $key, true )` | Read a field of a user |
| `update_user_meta( $id, $key, $value )` | Save a field of a user |

### Abilities

What the app lets agents and other programs do.

| Function | Use |
| --- | --- |
| `wp_register_ability_category( $name, $args )` | On `wp_abilities_api_categories_init` |
| `wp_register_ability( $name, $args )` | On `wp_abilities_api_init` |

### Input

| Function | Use |
| --- | --- |
| `wp_unslash( $value )` | Around every `$_GET` and `$_POST` |
| `sanitize_text_field( $text )` | One line of text |
| `sanitize_textarea_field( $text )` | Several lines of text |
| `sanitize_email( $text )` | An email address |
| `sanitize_key( $text )` | A name or code: small letters, digits, dashes, underscores |
| `sanitize_title( $text )` | Text for an address |
| `sanitize_url( $text )` | A web address to store |
| `is_email( $text )` | Is it an email address? |
| `absint( $value )` | A whole number that is not negative |
| `wp_kses_post( $html )` | HTML with only the tags that a post may have |
| `wp_slash( $data )` | Around data for `wp_insert_post()`, `wp_update_post()` and meta |

### Forms

A form goes to `admin_url( 'admin-post.php' )` with a hidden `action`, and arrives at the hooks `admin_post_<action>` and `admin_post_nopriv_<action>`.

| Function | Use |
| --- | --- |
| `wp_nonce_field( $action )` | Inside every form |
| `wp_verify_nonce( $nonce, $action )` | First thing when a form arrives |
| `check_admin_referer( $action )` | The same, and stops with a message |
| `wp_safe_redirect( $url )` | Send the browser on, then `exit` |
| `wp_die( $message, $title, $args )` | Stop with a message |
| `add_query_arg( $name, $value, $url )` | Add something to an address |

### Addresses and pages

| Function | Use |
| --- | --- |
| `home_url( $path )` | An address of the site |
| `admin_url( 'admin-post.php' )` | Where forms go |
| `plugins_url( $path, __FILE__ )` | The address of a file of the app |
| `get_permalink( $post )` | The page of an entry |
| `get_post_type_archive_link( $type )` | The page that lists a type |
| `is_front_page()` | Which page is this? |
| `is_page( $page )` | Which page is this? |
| `is_singular( $type )` | Which page is this? |
| `is_post_type_archive( $type )` | Which page is this? |
| `is_tax( $taxonomy )` | Which page is this? |
| `get_queried_object()` | The entry or term that this page is about |
| `get_query_var( $name )` | A value from the address, such as `paged` |
| `add_theme_support( $feature )` | `title-tag` puts a title on each page |
| `wp_enqueue_style( $name, $url, $needs, $version )` | On `wp_enqueue_scripts` |
| `wp_enqueue_script( $name, $url, $needs, $version, $args )` | On `wp_enqueue_scripts`. Scripts of WordPress, such as jQuery, are not there. |
| `wp_head()` | In every page, before `</head>` |
| `wp_body_open()` | In every page, after `<body>` |
| `wp_footer()` | In every page, before `</body>` |
| `language_attributes()` | In `<html>` |
| `body_class()` | In `<body>` |
| `bloginfo( $what )` | Print the `name` or `charset` of the site |
| `get_bloginfo( $what )` | Read it |

### Content on a page

| Function | Use |
| --- | --- |
| `get_the_title( $post )` | The title of an entry |
| `get_the_excerpt( $post )` | The summary of an entry |
| `wpautop( $text )` | Turn line breaks into paragraphs |
| `do_blocks( $content )` | Turn blocks into HTML |
| `wp_trim_words( $text, $count )` | Shorten a text |

### Text and dates

| Function | Use |
| --- | --- |
| `__( $text, $domain )` | Translate |
| `_x( $text, $context, $domain )` | Translate a word that has more than one meaning |
| `_n( $one, $many, $count, $domain )` | Translate with a number |
| `wp_date( $format, $timestamp )` | A date in the time zone and language of the site |
| `number_format_i18n( $number, $decimals )` | A number as people of the site write it |

### Hooks and errors

| Function | Use |
| --- | --- |
| `add_action( $hook, $callback )` | Only hooks from [Hooks](#hooks) |
| `add_filter( $hook, $callback )` | Only hooks from [Hooks](#hooks) |
| `is_wp_error( $value )` | Did it fail? |

### Work outside the page

| Function | Use |
| --- | --- |
| `wp_mail( $to, $subject, $message )` | Send an email. Playground does not send any. |
| `wp_schedule_event( $time, $interval, $hook )` | Repeat work. It runs when someone visits the site. |
| `wp_next_scheduled( $hook )` | Check before `wp_schedule_event()` |
| `wp_clear_scheduled_hook( $hook )` | Stop it, on deactivation |
| `wp_safe_remote_get( $url, $args )` | Read from another service |
| `wp_safe_remote_post( $url, $args )` | Send to another service |
| `wp_remote_retrieve_response_code( $response )` | What it answered |
| `wp_remote_retrieve_body( $response )` | What it answered |
| `wp_json_encode( $value )` | Write JSON |

## Safe to print

`echo` and `<?=` take only these, text in quotes, numbers and `(int)`. Several parts can be joined with a dot.

| Function | Use |
| --- | --- |
| `esc_html( $text )` | Text |
| `esc_attr( $text )` | Text in an attribute |
| `esc_url( $url )` | An address in `href`, `src` or `action` |
| `esc_textarea( $text )` | Text in a `<textarea>` |
| `esc_html__( $text, $domain )` | Translated text |
| `esc_attr__( $text, $domain )` | Translated text in an attribute |
| `esc_html_e( $text, $domain )` | The same, and prints it itself |
| `esc_attr_e( $text, $domain )` | The same, and prints it itself |
| `wp_kses_post( $html )` | HTML from people |
| `absint( $value )` | A number |
| `number_format_i18n( $number )` | A number |
| `wp_json_encode( $value )` | Data for a script, in `<script type="application/json">` |

## Hooks

`*` stands for a name.

| Hook | Use |
| --- | --- |
| `init` | Declare data |
| `after_setup_theme` | `add_theme_support()` |
| `template_include` | Choose the view of a page |
| `wp_enqueue_scripts` | Add styles and scripts |
| `pre_get_posts` | Change which entries a page lists |
| `query_vars` | Allow a new name in the address |
| `wp_abilities_api_categories_init` | Declare ability categories |
| `wp_abilities_api_init` | Declare abilities |
| `admin_post_*` | A form from someone who is signed in |
| `admin_post_nopriv_*` | A form from a visitor |
| `save_post_*` | An entry of a type was saved |
| `transition_post_status` | An entry was published or taken back |
| `cron_schedules` | Add an interval for scheduled work |

A hook that starts with the name of the app, such as `events_reminder`, is always allowed. Scheduled work uses one.

## Classes

| Class | Use |
| --- | --- |
| `WP_Error` | Say what went wrong |
| `WP_Query` | Find entries, when the number of pages matters |
| `WP_Post` | An entry |
| `WP_Term` | A term |
| `WP_User` | A user |
| `DateTimeImmutable` | Work with dates |
| `DateTimeZone` | Work with dates |
| `DateInterval` | Work with dates |

## PHP

| Function | Use |
| --- | --- |
| `count` `max` `min` `abs` `round` `floor` `ceil` `intdiv` `array_sum` `random_int` | Numbers |
| `trim` `ltrim` `rtrim` `strlen` `mb_strlen` `mb_substr` `mb_strtolower` `mb_strtoupper` `str_contains` `str_starts_with` `str_ends_with` `str_replace` `str_repeat` `str_pad` `explode` `implode` `sprintf` `number_format` `preg_match` `preg_split` `preg_quote` `strcmp` `strcasecmp` | Text |
| `array_map` `array_filter` `array_reduce` `array_keys` `array_values` `array_merge` `array_slice` `array_unique` `array_column` `array_combine` `array_fill_keys` `array_flip` `array_diff` `array_diff_key` `array_intersect` `array_intersect_key` `array_key_exists` `array_key_first` `array_key_last` `array_search` `array_reverse` `array_push` `array_pop` `array_shift` `array_unshift` `array_chunk` `array_is_list` `in_array` `range` `compact` `sort` `rsort` `usort` `uasort` `uksort` `ksort` `asort` `arsort` | Lists |
| `is_array` `is_string` `is_int` `is_numeric` `is_bool` | What is it? |
| `time` `strtotime` `gmdate` `checkdate` | Dates, always in UTC. `wp_date()` shows them. |
| `json_decode` | Read JSON |
| `defined` | The first line of each file |

## Added for this app

Only with the yes of the person.

| Function | Use |
| --- | --- |
