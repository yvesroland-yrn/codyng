<?php

namespace App\Inbox;

use RuntimeException;

/** Erreur d'un canal, avec un message compréhensible et sans aucun identifiant secret. */
class ChannelException extends RuntimeException {}
