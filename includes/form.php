<?php
/** Helper form Bootstrap: nilai lama (sticky) + pesan error per kolom. */

function form_value(array $v, string $name): string
{
    return (string)($v[$name] ?? '');
}

/** Input teks/tanggal/angka/textarea. Opsi: type, col, req, attrs, help, rows */
function fld(string $name, string $label, array $v, array $errors, array $o = []): void
{
    $type  = $o['type'] ?? 'text';
    $col   = $o['col'] ?? 'col-12 col-md-6';
    $attrs = $o['attrs'] ?? '';
    $inv   = isset($errors[$name]) ? ' is-invalid' : '';
    $id    = 'f_' . $name;

    echo '<div class="' . e($col) . '">';
    echo '<label class="form-label" for="' . e($id) . '">' . e($label);
    if (!empty($o['req'])) echo ' <span class="text-danger">*</span>';
    echo '</label>';
    if ($type === 'textarea') {
        echo '<textarea class="form-control' . $inv . '" id="' . e($id) . '" name="' . e($name) . '" rows="' . (int)($o['rows'] ?? 3) . '" ' . $attrs . '>'
            . e(form_value($v, $name)) . '</textarea>';
    } else {
        echo '<input class="form-control' . $inv . '" type="' . e($type) . '" id="' . e($id) . '" name="' . e($name)
            . '" value="' . e(form_value($v, $name)) . '" ' . $attrs . '>';
    }
    if (isset($o['help'])) echo '<div class="form-text">' . e($o['help']) . '</div>';
    if ($inv) echo '<div class="invalid-feedback">' . e($errors[$name]) . '</div>';
    echo '</div>';
}

/** Dropdown. $options = [nilai => label]. Opsi: col, req, placeholder, help */
function sel(string $name, string $label, array $options, array $v, array $errors, array $o = []): void
{
    $col = $o['col'] ?? 'col-12 col-md-6';
    $inv = isset($errors[$name]) ? ' is-invalid' : '';
    $cur = form_value($v, $name);
    $id  = 'f_' . $name;

    echo '<div class="' . e($col) . '">';
    echo '<label class="form-label" for="' . e($id) . '">' . e($label);
    if (!empty($o['req'])) echo ' <span class="text-danger">*</span>';
    echo '</label>';
    echo '<select class="form-select' . $inv . '" id="' . e($id) . '" name="' . e($name) . '">';
    echo '<option value="">' . e($o['placeholder'] ?? 'Pilih...') . '</option>';
    foreach ($options as $val => $text) {
        echo '<option value="' . e($val) . '"' . ((string)$val === $cur ? ' selected' : '') . '>' . e($text) . '</option>';
    }
    echo '</select>';
    if (isset($o['help'])) echo '<div class="form-text">' . e($o['help']) . '</div>';
    if ($inv) echo '<div class="invalid-feedback">' . e($errors[$name]) . '</div>';
    echo '</div>';
}

function valid_date(string $d): bool
{
    $x = DateTime::createFromFormat('!Y-m-d', $d);
    return $x !== false && $x->format('Y-m-d') === $d;
}

function text_len(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
}