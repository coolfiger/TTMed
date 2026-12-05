<?php

namespace App\Inventory;

/** A rule was broken (not enough stock, expired batch, no permission). Safe to show staff. */
class InventoryException extends \RuntimeException {}
