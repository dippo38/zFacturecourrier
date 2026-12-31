<?php
/* Copyright (C) 2026 DIPPO <https://dippo.fr>
 * GPL v3+ - see LICENSE
 */

include_once DOL_DOCUMENT_ROOT . '/core/modules/DolibarrModules.class.php';

class modZFacturecourrier extends DolibarrModules
{
	public function __construct($db)
	{
		$this->db = $db;
		$this->numero = 104520;

		$this->rights_class   = 'zfacturecourrier';
		$this->family         = "technic";
		$this->module_position = '92';
		$this->name           = preg_replace('/^mod/i', '', get_class($this));
		$this->description    = "ZFcModuleDesc";
		$this->descriptionlong = "ZFcModuleDescLong";
		$this->editor_name    = 'DIPPO - David GLANTERNIK';
		$this->editor_url     = 'https://dippo.fr';
		$this->version        = '1.0.0';
		$this->const_name     = 'MAIN_MODULE_' . strtoupper($this->name);
		$this->picto          = 'sending';

		$this->module_parts = array(
			'hooks' => array('invoicecard', 'invoicelist'),
		);

		$this->dirs = array(0 => '/zfacturecourrier');

		$this->config_page_url = array('zfacturecourrier_setup.php@zfacturecourrier');

		$this->hidden       = false;
		$this->depends      = array();
		$this->requiredby   = array();
		$this->conflictwith = array();
		$this->langfiles    = array("zfacturecourrier");

		$this->const = array(
			0 => array('ZFACTURECOURIER_MERGE', 'yesno', '1', 'Merge invoice pages into the letter PDF', 0, 'current'),
			1 => array('ZFACTURECOURIER_ENVELOPE', 'yesno', '0', 'Add a windowed envelope page', 0, 'current'),
		);

		$this->tabs   = array();
		$this->boxes  = array();
		$this->rights = array();
		$this->menu   = array();

		$this->phpmin = array(8, 0);
		$this->need_dolibarr_version = array(22, 0, -1);
		$this->need_javascript_ajax = 0;
	}

	/**
	 * Enable the module: create the extrafields.
	 * Extrafield creation failure now aborts with a real error instead of a silent KO.
	 */
	public function init($options = '')
	{
		global $langs;

		require_once DOL_DOCUMENT_ROOT . '/core/class/extrafields.class.php';

		$extrafields = new ExtraFields($this->db);
		$errors      = array();

		if (!$extrafields->getAttribute('zfc_courrier', 'societe')) {
			$res = $extrafields->addExtraField(
				'zfc_courrier',
				$langs->transnoentities('ZFcExtraTiers'),
				'boolean',
				100,
				'',
				'societe',
				0, // unique
				0, // required
				'', // default
				'', // param
				1, // always editable
				'', // perms
				'', // list
				$langs->transnoentities('ZFcExtraTiersHelp') // help
			);
			if ($res < 0) {
				$errors[] = 'zfc_courrier (societe): ' . ($extrafields->error ?: 'unknown error');
			}
		}

		if (!$extrafields->getAttribute('zfc_courrierpdf', 'facture')) {
			$res = $extrafields->addExtraField(
				'zfc_courrierpdf',
				$langs->transnoentities('ZFcExtraPdf'),
				'boolean',
				100,
				'',
				'facture',
				0,
				0,
				'',
				'',
				1
			);
			if ($res < 0) {
				$errors[] = 'zfc_courrierpdf (facture): ' . ($extrafields->error ?: 'unknown error');
			}
		}

		if (!$extrafields->getAttribute('zfc_courrierdate', 'facture')) {
			$res = $extrafields->addExtraField(
				'zfc_courrierdate',
				$langs->transnoentities('ZFcExtraPdfDate'),
				'datetime',
				101,
				'',
				'facture',
				0,
				0,
				'',
				'',
				1
			);
			if ($res < 0) {
				$errors[] = 'zfc_courrierdate (facture): ' . ($extrafields->error ?: 'unknown error');
			}
		}

		if (!empty($errors)) {
			$this->errors = $errors;
			foreach ($errors as $e) {
				dol_syslog('modZFacturecourrier::init — ' . $e, LOG_ERR);
			}
			/* Return 0 → Dolibarr will refuse to activate the module. */
			return 0;
		}

		$sql = array();
		return $this->_init($sql, $options);
	}

	public function remove($options = '')
	{
		$sql = array();
		return $this->_remove($sql, $options);
	}
}