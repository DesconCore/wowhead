<?php

/**
 * Loads the core files listed by WoW_Loader.php.
 *
 * Post-load callbacks are called in a PHP 8 safe way: static methods are
 * called statically, instance methods on a fresh instance. Calling a
 * non-static method statically is a fatal error on PHP 8.
 */

define('PROJECT_NAME', 'wowhead');

function LoadClasses(&$classes)
{
    if (!is_array($classes)) {
        die('<strong>Fatal Error:</strong> no classes found!');
    }

    $errors = '';
    $callbacks = array();
    foreach ($classes as $file) {
        if (!@include($file['path'])) {
            $errors .= '<li><strong>Fatal Error:</strong> unable to load <b>'
                . htmlspecialchars($file['title'], ENT_QUOTES, 'UTF-8')
                . '</b> (' . htmlspecialchars($file['path'], ENT_QUOTES, 'UTF-8') . ')!</li>';
        } elseif (isset($file['postLoadEventClass'], $file['postLoadEventMethod'])) {
            $callbacks[] = array($file['postLoadEventClass'], $file['postLoadEventMethod']);
        }
    }

    if ($errors !== '') {
        die('<em><strong style="color:#ff0000">Some error(s) appeared during classes loading:</strong></em><ul>'
            . $errors . '</ul>Please make sure you have the full package.');
    }

    foreach ($callbacks as $callback) {
        list($className, $methodName) = $callback;
        if (!method_exists($className, $methodName)) {
            continue;
        }
        $method = new ReflectionMethod($className, $methodName);
        if ($method->isStatic()) {
            $className::$methodName();
        } else {
            $instance = new $className();
            $instance->$methodName();
        }
    }
    return true;
}
