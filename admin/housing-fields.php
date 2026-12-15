<?php
function admin_housing_value(string $value, array $field): ?string {
    [$label, $type, $limit] = $field;
    if ($value === '') {
        if ($field[3] ?? false) { throw new InvalidArgumentException($label . ' is required.'); }
        return null;
    }
    $min = $field[4] ?? 0;
    $scale = $field[5] ?? 0;
    switch ($type) {
        case 'select':
            $valid = array_key_exists($value, $limit);
            $hint = 'Choose an option from the list.';
            break;
        case 'zip':
            $valid = preg_match('/\A[0-9]{5}(?:-[0-9]{4})?\z/', $value);
            $hint = 'Use a five-digit ZIP code or ZIP+4.';
            break;
        case 'state':
            $valid = preg_match('/\A[A-Za-z]{2}\z/', $value);
            $hint = 'Use a two-letter state abbreviation.';
            break;
        case 'decimal':
            $valid = preg_match('/\A-?[0-9]+(?:\.[0-9]{1,' . $scale . '})?\z/', $value)
                && $value >= $min && $value <= $limit;
            $hint = "Enter a number from $min to $limit with up to $scale decimal places.";
            break;
        case 'integer':
            $valid = preg_match('/\A-?[0-9]+\z/', $value) && $value >= $min && $value <= $limit;
            $hint = "Enter a whole number from $min to $limit.";
            break;
        case 'textarea':
            $valid = strlen($value) <= $limit && preg_match('//u', $value);
            $hint = "Enter valid text up to $limit bytes.";
            break;
        default:
            $length = preg_match_all('/./us', $value);
            $valid = $length !== false && $length <= $limit;
            $hint = "Enter valid text up to $limit characters.";
    }
    if (!$valid) {
        throw new InvalidArgumentException($label . '. ' . $hint);
    }
    return $type === 'state' ? strtoupper($value) : $value;
}

function admin_render_housing_field(string $column, array $field, string $value): void {
    [$label, $type, $limit] = $field;
    $required = ($field[3] ?? false) ? ' required' : '';
    ?>
    <label for="<?= escape($column) ?>"><?= escape($label) ?></label>
    <?php if ($type === 'select') { ?>
        <select id="<?= escape($column) ?>" name="<?= escape($column) ?>"<?= $required ?>>
            <option value=""><?= $required ? 'Choose an option' : 'Unspecified' ?></option>
            <?php foreach ($limit as $key => $caption) { ?>
                <option value="<?= escape($key) ?>"<?= $value === (string)$key ? ' selected' : '' ?>><?= escape($caption) ?></option>
            <?php } ?>
        </select>
    <?php } elseif ($type === 'textarea') { ?>
        <textarea id="<?= escape($column) ?>" name="<?= escape($column) ?>" rows="5" maxlength="<?= (int)$limit ?>"><?= escape($value) ?></textarea>
    <?php } elseif (in_array($type, ['decimal', 'integer'], true)) { ?>
        <input type="number" id="<?= escape($column) ?>" name="<?= escape($column) ?>" value="<?= escape($value) ?>"
            min="<?= escape($field[4] ?? 0) ?>" max="<?= escape($limit) ?>" step="<?= escape(10 ** -($field[5] ?? 0)) ?>"<?= $required ?>>
    <?php } else { ?>
        <input type="text" id="<?= escape($column) ?>" name="<?= escape($column) ?>"
            value="<?= escape($value) ?>" maxlength="<?= (int)$limit ?>"<?= $required ?>>
    <?php }
}
