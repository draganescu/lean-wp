# Common WordPress functions

What a small app needs most. You may use everything else in WordPress too.

## Data

Content is a post type with its meta and taxonomies. Records that you count, search by value or keep unique go in a table of the app. Settings are options.

| Function | Use |
| --- | --- |
| `register_post_type( $name, $args )` | Declare a kind of content, on `init` |
| `register_post_meta( $type, $key, $args )` | Declare a field, with `type`, `single` and `sanitize_callback` |
| `register_taxonomy( $name, $type, $args )` | Declare a way to group content |
| `register_activation_hook( __FILE__, $callback )` | Run once when the app is switched on |
| `register_deactivation_hook( __FILE__, $callback )` | Run once when the app is switched off |
| `get_posts( $args )` | Find entries. Always set `numberposts`. |
| `get_post( $id )` | Read one entry |
| `get_post_type( $post )` | Check what an entry is, before using an ID from outside |
| `get_post_status( $post )` | Check if an entry is published |
| `get_post_meta( $id, $key, true )` | Read a field |
| `update_post_meta( $id, $key, $value )` | Save a field. Text goes through `wp_slash()` first. |
| `delete_post_meta( $id, $key )` | Delete a field |
| `wp_insert_post( $data, true )` | Add an entry. Text goes through `wp_slash()` first. |
| `wp_update_post( $data, true )` | Change an entry. Text goes through `wp_slash()` first. |
| `wp_trash_post( $id )` | Remove an entry so that it can come back |
| `get_terms( $args )` | List the terms of a taxonomy |
| `get_the_terms( $post, $taxonomy )` | Read the terms of an entry |
| `wp_set_object_terms( $id, $terms, $taxonomy )` | Set the terms of an entry |
| `get_term_link( $term )` | The address of a term |
| `dbDelta( $sql )` | Make or change a table of the app. Needs `wp-admin/includes/upgrade.php`. |
| `$wpdb->prepare( $sql, ...$values )` | Around every query with values |
| `$wpdb->insert( $table, $row )` | Add a row |
| `$wpdb->get_results( $sql )` | Read rows |
| `$wpdb->get_var( $sql )` | Read one value, such as a count |
| `$wpdb->query( $sql )` | Any other query. Returns the number of rows changed. |
| `get_option( $name, $default )` | Read a setting |
| `update_option( $name, $value )` | Save a setting |
| `delete_option( $name )` | Delete a setting |
| `get_transient( $name )` | Read a value kept for a while |
| `set_transient( $name, $value, $seconds )` | Keep a value for a while |
| `delete_transient( $name )` | Forget it |

## People and permissions

| Function | Use |
| --- | --- |
| `current_user_can( $capability, $id )` | Check a permission before every action that is not for everyone |
| `is_user_logged_in()` | Is someone signed in? |
| `get_current_user_id()` | Who is signed in |
| `get_userdata( $id )` | Read a user |
| `get_user_meta( $id, $key, true )` | Read a field of a user |
| `update_user_meta( $id, $key, $value )` | Save a field of a user |

## Abilities

What the app lets agents and other programs do.

| Function | Use |
| --- | --- |
| `wp_register_ability_category( $name, $args )` | On `wp_abilities_api_categories_init` |
| `wp_register_ability( $name, $args )` | On `wp_abilities_api_init` |

## Input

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
| `wp_slash( $data )` | Around text for `wp_insert_post()`, `wp_update_post()` and meta |

## Forms

A form goes to `admin_url( 'admin-post.php' )` with a hidden `action`, and arrives at the hooks `admin_post_<action>` and `admin_post_nopriv_<action>`.

| Function | Use |
| --- | --- |
| `wp_nonce_field( $action )` | Inside every form |
| `wp_verify_nonce( $nonce, $action )` | First thing when a form arrives |
| `check_admin_referer( $action )` | The same, and stops with a message |
| `wp_safe_redirect( $url )` | Send the browser on, then `exit` |
| `wp_die( $message, $title, $args )` | Stop with a message |
| `add_query_arg( $name, $value, $url )` | Add something to an address |

## Addresses and pages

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

## Content on a page

| Function | Use |
| --- | --- |
| `get_the_title( $post )` | The title of an entry |
| `get_the_excerpt( $post )` | The summary of an entry |
| `wpautop( $text )` | Turn line breaks into paragraphs |
| `do_blocks( $content )` | Turn blocks into HTML |
| `wp_trim_words( $text, $count )` | Shorten a text |

## Text and dates

| Function | Use |
| --- | --- |
| `__( $text, $domain )` | Translate |
| `_x( $text, $context, $domain )` | Translate a word that has more than one meaning |
| `_n( $one, $many, $count, $domain )` | Translate with a number |
| `wp_date( $format, $timestamp )` | A date in the time zone and language of the site |
| `number_format_i18n( $number, $decimals )` | A number as people of the site write it |

## Hooks and errors

| Function | Use |
| --- | --- |
| `add_action( $hook, $callback )` | Run code at a hook of WordPress |
| `add_filter( $hook, $callback )` | Change a value at a hook of WordPress |
| `is_wp_error( $value )` | Did it fail? |

## Work outside the page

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

## Output

Every value in a view goes through one of these, or through `wp_kses_post()`.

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
