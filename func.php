<?php
/**
 * @package uniqform function
 * Helper pembuat elemen form. Semua output di-escape.
 */
if (! defined('ABSPATH')) {
    exit;
}

class Forms
{
    private function attrs($args)
    {
        $out = '';
        foreach ((array) $args as $key => $arg) {
            if (in_array($key, ['label', 'placehoder'], true)) {
                continue;
            }
            $out .= ' '.esc_attr($key).'="'.esc_attr($arg).'"';
        }

        return $out;
    }

    private function label($title, $args, $mandatory, $for = '', $id = '')
    {
        $hidden = (isset($args['label']) && $args['label'] === 'none') ? 'd-none' : '';
        echo '<label class="'.esc_attr($hidden).'"'.($for ? ' for="'.esc_attr($for).'"' : '').($id ? ' id="'.esc_attr($id).'"' : '').'>'
            .esc_html(ucfirst($title)).($mandatory ? '<span class="required">*</span>' : '').'</label>';
    }

    public function text($title, $name, $id, $type, $value = null, $class = null, $args = null, $mandatory = null)
    {
        echo '<div class="form-container"><div class="form-container wrapper">';
        $this->label($title, $args, $mandatory, $id);
        if ($type !== 'textarea') {
            echo '<input type="'.esc_attr($type).'" name="'.esc_attr($name).'" class="pxa_text '.esc_attr((string) $class).'" id="'.esc_attr($id).'" value="'.esc_attr((string) $value).'"'.$this->attrs($args).' />';
        } else {
            echo '<textarea name="'.esc_attr($name).'" id="'.esc_attr($id).'" cols="30" rows="4"'.$this->attrs($args).'>'.esc_textarea((string) $value).'</textarea>';
        }
        echo '</div></div>';
    }

    public function select($title, $name, $id, $value = [], $class = null, $args = null, $mandatory = null)
    {
        $class = trim('pxa_select '.(string) $class);
        echo '<div class="form-container pxa_form__Container"><div class="form-container wrapper pxa_form__Wrapper">';
        $this->label($title, $args, $mandatory, $id);
        echo '<select name="'.esc_attr($name).'" id="'.esc_attr($id).'" class="'.esc_attr($class).'"'.$this->attrs($args).'>';
        if (! empty($args['placehoder'])) {
            echo '<option value="">--'.esc_html($args['placehoder']).'--</option>';
        }
        foreach ((array) $value as $key => $val) {
            echo '<option value="'.esc_attr($key).'">'.esc_html($val).'</option>';
        }
        echo '</select></div></div>';
    }

    public function radio($title, $name, $id, $values = [], $class = null, $args = null, $mandatory = null)
    {
        echo '<div class="form-container pxa_form__Container"><div class="form-container wrapper pxa_form__Wrapper">';
        $this->label($title, $args, $mandatory, '', $name);
        echo '<div class="radio-flex">';
        foreach ((array) $values as $key => $value) {
            $rid = $name.'_'.sanitize_key($key);
            echo '<div class="radio"><label for="'.esc_attr($rid).'">'.esc_html($value).'</label>'
                .'<input type="radio" id="'.esc_attr($rid).'" name="'.esc_attr($name).'" class="'.esc_attr($name).'" value="'.esc_attr($key).'"></div>';
        }
        echo '</div></div></div>';
    }

    public function button($title, $name, $id, $type, $value = null, $class = null)
    {
        echo '<input type="'.esc_attr($type).'" name="'.esc_attr($name).'" class="pxa_button '.esc_attr((string) $class).'" id="'.esc_attr($id).'" value="'.esc_attr($title).'" />';
    }
}
