<?php
/**
 * @package     Joomla.Plugin
 * @subpackage  System.auth_google_jokovlog
 * @author      Jokovlog | Joko Supriyanto | Universitas Siber Muhamadiyah
 * @copyright   Copyright (C) 2025 Jokovlog. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('JPATH_BASE') or die;

// =================================================================
// FIX: Check each class individually before creating an alias
// =================================================================
if (!class_exists('Joomla\CMS\Form\FormField')) {
    class_alias('JFormField', 'Joomla\CMS\Form\FormField');
}
if (!class_exists('Joomla\CMS\Factory')) {
    class_alias('JFactory', 'Joomla\CMS\Factory');
}
if (!class_exists('Joomla\CMS\Uri\Uri')) {
    class_alias('JUri', 'Joomla\CMS\Uri\Uri');
}
// =================================================================

use Joomla\CMS\Form\FormField;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Factory;

class JFormFieldAdminredirecturi extends FormField
{
    protected $type = 'Adminredirecturi';

    protected function getInput()
    {
        static $scriptAdded = false;
        if (!$scriptAdded) {
            $script = "
            function copyUriToClipboard(inputId, buttonEl) {
                var input = document.getElementById(inputId);
                if (input && navigator.clipboard) {
                    navigator.clipboard.writeText(input.value).then(function() {
                        var originalText = buttonEl.innerHTML;
                        buttonEl.innerHTML = 'Copied!';
                        setTimeout(function() {
                            buttonEl.innerHTML = originalText;
                        }, 2000);
                    }).catch(function(err) {
                        alert('Failed to copy URL.');
                    });
                } else if (input) {
                    // Fallback for older browsers
                    input.select();
                    document.execCommand('copy');
                    var originalText = buttonEl.innerHTML;
                    buttonEl.innerHTML = 'Copied!';
                    setTimeout(function() {
                        buttonEl.innerHTML = originalText;
                    }, 2000);
                }
            }";
            Factory::getDocument()->addScriptDeclaration($script);
            $scriptAdded = true;
        }

        $uri = rtrim(Uri::root(), '/') . '/administrator/index.php?option=com_ajax&plugin=auth_google_jokovlog&group=system&format=json';

        $html = '<div class="input-group">';
        $html .= '  <input type="text" class="form-control" id="' . $this->id . '" name="' . $this->name . '" value="' . htmlspecialchars($uri, ENT_COMPAT, 'UTF-8') . '" readonly>';
        $html .= '  <div class="input-group-append">';
        $html .= '      <button type="button" class="btn btn-secondary" onclick="copyUriToClipboard(\'' . $this->id . '\', this);" title="Copy to Clipboard">';
        $html .= '          <span class="icon-copy" aria-hidden="true"></span> Copy to Google Auth';
        $html .= '      </button>';
        $html .= '  </div>';
        $html .= '</div>';

        return $html;
    }
}