<?php

require_once dirname(__DIR__) . '/bootstrap.php';

DonorPortalService::logout();

Support::redirect('/minha-conta/');
