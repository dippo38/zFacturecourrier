<?php
/* Copyright (C) 2026 DIPPO <https://dippo.fr>
 * GPL v3+ - see LICENSE
 */

/**
 * \file    htdocs/custom/zfacturecourrier/class/actions_zfacturecourrier.class.php
 * \ingroup zfacturecourrier
 */

require_once DOL_DOCUMENT_ROOT . '/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';

class ActionsZFacturecourrier
{
	/** @var DoliDB */
	private $db;

	/** @var string Hook output for Dolibarr (MUST be lowercase 'resprints') */
	public $resprints = '';

	/** @var string Legacy alias for Dolibarr < v13 */
	public $resPrint = '';

	/** @var string */
	public $error = '';

	/** @var array */
	public $errors = array();

	/** @var array */
	public $results = array();

	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Check hook context (supports both 'context' and legacy 'currentcontext' keys).
	 */
	private function isContext(array $parameters, $context)
	{
		$current = $parameters['context'] ?? ($parameters['currentcontext'] ?? '');
		if ($current === '') {
			return false;
		}
		$parts = explode(':', (string) $current);
		return in_array($context, $parts, true);
	}

	/**
	 * Does this thirdparty want invoices by postal mail? (extrafield zfc_courrier)
	 */
	private function socWantsMail($socid)
	{
		static $cache = array();

		$socid = (int) $socid;
		if ($socid <= 0) {
			return false;
		}
		if (!array_key_exists($socid, $cache)) {
			$cache[$socid] = false;
			$sql = 'SELECT zfc_courrier FROM ' . MAIN_DB_PREFIX . 'societe_extrafields WHERE fk_object = ' . $socid;
			$resql = $this->db->query($sql);
			if ($resql) {
				$obj = $this->db->fetch_object($resql);
				if ($obj && (int) $obj->zfc_courrier == 1) {
					$cache[$socid] = true;
				}
				$this->db->free($resql);
			}
		}
		return $cache[$socid];
	}

	/**
	 * Fill $object->array_options for an invoice.
	 */
	private function loadInvoiceOptions($object)
	{
		if (!isset($object->array_options) || !is_array($object->array_options)
			|| !array_key_exists('options_zfc_courrierpdf', $object->array_options)
		) {
			if (method_exists($object, 'fetch_optionals')) {
				$object->fetch_optionals();
			}
		}
	}

	/**
	 * Redirect to invoice card.
	 */
	private function redirectToInvoice($object)
	{
		$base = $_SERVER['SCRIPT_NAME'] ?? '';
		$url = $base . '?id=' . ((int) $object->id);
		header('Location: ' . $url);
		exit;
	}

	/**
	 * Format the extrafield date safely.
	 */
	private function formatMailDate($rawDate)
	{
		if (empty($rawDate)) {
			return '';
		}
		$ts = dol_stringtotime($rawDate);
		if (!$ts) {
			return '';
		}
		return dol_print_date($ts, 'dayhour');
	}

	/* =====================================================================
	 * Hook: formObjectOptions — warning banner on invoice card
	 * ===================================================================== */

	public function formObjectOptions($parameters, &$object, &$action, $hookmanager)
	{
		global $langs;

		if (!$this->isContext($parameters, 'invoicecard') || !is_object($object) || $object->element != 'facture') {
			return 0;
		}
		if (!$this->socWantsMail($object->socid)) {
			return 0;
		}

		$this->loadInvoiceOptions($object);

		if (!empty($object->array_options['options_zfc_courrierpdf'])) {
			$datetxt = $this->formatMailDate($object->array_options['options_zfc_courrierdate'] ?? '');
			$msg = $langs->trans('ZFcAlertMailed', $datetxt);
		} else {
			$msg = $langs->trans('ZFcAlertPending');
		}

		$this->resprints = '<div class="warning" style="padding: 6px;">' . img_warning() . ' ' . $msg . '</div>';

		return 1;
	}

	/* =====================================================================
	 * Hooks: invoice list — SQL columns, JOIN, header, cells
	 * NOTE: use $this->resprints (lowercase), NOT $this->resPrint
	 * ===================================================================== */

	public function printFieldListSelect($parameters, &$object, &$action, $hookmanager)
	{
		if (!$this->isContext($parameters, 'invoicelist')) {
			return 0;
		}
		$this->resprints = ', zfcsoce.zfc_courrier AS zfc_courrierflag, zfcfe.zfc_courrierpdf AS zfc_courrierpdf, zfcfe.zfc_courrierdate AS zfc_courrierdate';
		return 1;
	}

	public function printFieldListFrom($parameters, &$object, &$action, $hookmanager)
	{
		if (!$this->isContext($parameters, 'invoicelist')) {
			return 0;
		}
		$this->resprints  = ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe_extrafields AS zfcsoce ON zfcsoce.fk_object = f.fk_soc';
		$this->resprints .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'facture_extrafields AS zfcfe ON zfcfe.fk_object = f.rowid';
		return 1;
	}

	public function printFieldListTitle($parameters, &$object, &$action, $hookmanager)
	{
		global $langs;

		if (!$this->isContext($parameters, 'invoicelist')) {
			return 0;
		}

		$this->resprints = '<th class="wrapcolumlist center">'
			. img_picto('', 'sending', 'class="paddingrightonly"')
			. dol_escape_htmltag($langs->trans('ZFcListTitle'))
			. '</th>';

		/* Single nbfield increment (title is printed once per column) */
		if (isset($parameters['totalarray']['nbfield'])) {
			$parameters['totalarray']['nbfield']++;
		}

		return 1;
	}

	public function printFieldListValue($parameters, &$object, &$action, $hookmanager)
	{
		global $langs;

		if (!$this->isContext($parameters, 'invoicelist')) {
			return 0;
		}

		$obj = isset($parameters['obj']) ? $parameters['obj'] : null;

		$out = '<td class="center nowraponall">';
		if ($obj && !empty($obj->zfc_courrierflag)) {
			if (!empty($obj->zfc_courrierpdf)) {
				$datetxt = $this->formatMailDate($obj->zfc_courrierdate ?? '');
				$out .= img_picto($langs->trans('ZFcAlertMailed', $datetxt), 'fonta_send_check_green');
			} else {
				$out .= img_picto($langs->trans('ZFcAlertPending'), 'fonta_send_orange');
			}
		}
		$out .= '</td>';

		$this->resprints = $out;
		/* nbfield already incremented in printFieldListTitle — do NOT increment again */
		return 1;
	}

	/* =====================================================================
	 * Hook: addMoreActionsButtons — button on invoice card
	 * ===================================================================== */

	public function addMoreActionsButtons($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $user;

		if (!$this->isContext($parameters, 'invoicecard') || !is_object($object) || $object->element != 'facture') {
			return 0;
		}
		if (empty($user->rights->facture->lire)) {
			return 0;
		}
		if ((int) $object->statut != Facture::STATUS_VALIDATED && (int) $object->statut != Facture::STATUS_CLOSED) {
			return 0;
		}

		$self  = dol_escape_htmltag($_SERVER['SCRIPT_NAME'] ?? '');
		$token = newToken();

		$url = $self . '?id=' . ((int) $object->id)
			. '&action=buildpdfcourrier'
			. '&token=' . urlencode($token);

		$this->resprints = '<a class="butAction" href="' . dol_escape_htmltag($url) . '">'
			. img_picto('', 'sending', 'class="paddingrightonly"')
			. dol_escape_htmltag($langs->trans('ZFcBuildButton'))
			. '</a>';

		return 1;
	}

	/* =====================================================================
	 * Hook: doActions — handle buildpdfcourrier (with CSRF check)
	 * ===================================================================== */

	public function doActions($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $user, $conf, $mysoc;

		if (!$this->isContext($parameters, 'invoicecard') || !is_object($object) || $object->element != 'facture') {
			return 0;
		}

		if (GETPOST('action', 'aZ09') != 'buildpdfcourrier') {
			return 0;
		}

		/* CSRF check (fix: was missing) */
		$postToken = GETPOST('token', 'alpha');
		if (empty($_SESSION['newtoken']) || $postToken === '' || $postToken !== $_SESSION['newtoken']) {
			accessforbidden();
			exit;
		}

		if (empty($user->rights->facture->lire)) {
			accessforbidden();
			exit;
		}

		if ((int) $object->statut != Facture::STATUS_VALIDATED && (int) $object->statut != Facture::STATUS_CLOSED) {
			setEventMessages($langs->trans('ZFcErrorNotValidated'), null, 'errors');
			$this->redirectToInvoice($object);
		}

		/* --- 1. Ensure the standard invoice PDF exists --- */
		$dir = $conf->facture->multidir_output[isset($object->entity) ? $object->entity : $conf->entity];
		$invoicefile = $dir . '/' . $object->ref . '/' . $object->ref . '.pdf';

		if (!dol_is_file($invoicefile)) {
			if (empty($object->model_pdf)) {
				$object->model_pdf = getDolGlobalString('FACTURE_ADDON_PDF', 'sponge');
			}
			$result = $object->generateDocument($object->model_pdf, $langs, 0, 0, 0);
			if ($result <= 0) {
				setEventMessages($object->error, $object->errors, 'errors');
				$this->redirectToInvoice($object);
			}
		}
		if (!dol_is_file($invoicefile)) {
			setEventMessages($langs->trans('ZFcErrorInvoicePdf'), null, 'errors');
			$this->redirectToInvoice($object);
		}

		/* --- 2. Customer --- */
		$soc = new Societe($this->db);
		if ($soc->fetch($object->socid) <= 0) {
			setEventMessages($langs->trans('ZFcErrorCustomer'), null, 'errors');
			$this->redirectToInvoice($object);
		}

		/* --- 3. Build the letter PDF and merge the invoice --- */
		require_once DOL_DOCUMENT_ROOT . '/core/lib/pdf.lib.php';
		require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';

		$pdf = pdf_getInstance(getDolGlobalString('MAIN_PDF_FORMAT', 'A4'));
		if (is_string($pdf) && $pdf != '') {
			setEventMessages($pdf, null, 'errors');
			$this->redirectToInvoice($object);
		}

		$pdf->SetTitle($langs->trans('ZFcPdfTitle', $object->ref));
		$pdf->SetAuthor($mysoc->name);
		$pdf->SetMargins(15, 18, 15);
		$pdf->SetAutoPageBreak(true, 18);
		$pdf->AddPage();

		$sender    = $this->addressBlock($mysoc);
		$recipient = $this->addressBlock($soc);

		$pdf->SetFont('helvetica', 'B', 11);
		$pdf->SetXY(15, 20);
		$pdf->MultiCell(80, 5, $mysoc->name, 0, 'L');
		$pdf->SetFont('helvetica', '', 9);
		$pdf->SetXY(15, 27);
		$pdf->MultiCell(80, 4.5, $sender, 0, 'L');

		$pdf->SetFont('helvetica', '', 10);
		$pdf->SetXY(110, 20);
		$pdf->MultiCell(70, 5, dol_print_date($object->date ? $object->date : dol_now(), 'day', 'auto', $langs), 0, 'R');

		$pdf->SetFont('helvetica', 'B', 11);
		$pdf->SetXY(15, 48);
		$pdf->MultiCell(85, 5.5, $recipient, 0, 'L');

		$invoicep = $object->date ? dol_print_date($object->date, 'day', 'auto', $langs) : '';
		$substitutionarray = array(
			'{REF}'       => $object->ref,
			'{DATE}'      => $invoicep,
			'{CLIENT}'    => $soc->name,
			'{TOTAL_HT}'  => price($object->total_ht, 0, $langs, 1, -1, -1, $conf->currency),
			'{TOTAL_TTC}' => price($object->total_ttc, 0, $langs, 1, -1, -1, $conf->currency),
			'{SOCIETE}'   => $mysoc->name,
		);

		$pdf->SetFont('helvetica', 'B', 11);
		$pdf->SetXY(15, 92);
		$pdf->MultiCell(
			180,
			6,
			$langs->trans(
				'ZFcLetterSubject',
				$object->ref,
				$invoicep,
				price($object->total_ttc, 0, $langs, 1, -1, -1, $conf->currency)
			),
			0,
			'L'
		);

		$body = $this->getLetterBody();
		$body = str_replace('\n', "\n", $body);
		$body = strtr($body, $substitutionarray);
		$pdf->SetFont('helvetica', '', 10);
		$pdf->SetXY(15, 104);
		$pdf->MultiCell(180, 5.5, $body, 0, 'L');

		if (getDolGlobalInt('ZFACTURECOURIER_ENVELOPE')) {
			$pdf->AddPage();
			$pdf->SetFont('helvetica', '', 8);
			$pdf->SetXY(15, 15);
			$pdf->MultiCell(60, 4, $mysoc->name . "\n" . $mysoc->zip . ' ' . $mysoc->town, 0, 'L');
			$pdf->SetFont('helvetica', '', 11);
			$pdf->SetXY(25, 48);
			$pdf->MultiCell(90, 6, $recipient, 0, 'L');
		}

		if (getDolGlobalInt('ZFACTURECOURIER_MERGE', 1)) {
			if (method_exists($pdf, 'setSourceFile') && method_exists($pdf, 'importPage')) {
				$pagecount = $pdf->setSourceFile($invoicefile);
				for ($i = 1; $i <= $pagecount; $i++) {
					$tplIdx = $pdf->importPage($i);
					if ($tplIdx !== false) {
						$s = $pdf->getTemplatesize($tplIdx);
						$pdf->AddPage($s['h'] > $s['w'] ? 'P' : 'L');
						$pdf->useTemplate($tplIdx);
					}
				}
			} else {
				setEventMessages($langs->trans('ZFcMergeNotSupported'), null, 'warnings');
			}
		}

		$outname = $object->ref . '_courrier.pdf';
		$outfile = $dir . '/' . $object->ref . '/' . $outname;

		$pdf->Output($outfile, 'F');
		dolChmod($outfile);

		$this->markInvoiceMailed($object);

		$downloadurl = DOL_URL_ROOT . '/document.php?modulepart=facture&attachment=1&file=' . urlencode($object->ref . '/' . $outname);
		setEventMessages(
			$langs->trans('ZFcPdfGenerated', '<a href="' . $downloadurl . '" target="_blank">' . $outname . '</a>'),
			null
		);

		/* Regenerate CSRF token for the next request */
		newToken();

		$this->redirectToInvoice($object);
	}

	/* =====================================================================
	 * Helpers
	 * ===================================================================== */

	private function addressBlock($company)
	{
		$block = '';
		if (!empty($company->name)) {
			$block .= $company->name;
		}
		if (!empty($company->address)) {
			$block .= "\n" . $company->address;
		}
		if (!empty($company->zip) || !empty($company->town)) {
			$block .= "\n" . trim($company->zip . ' ' . $company->town);
		}
		if (!empty($company->country)) {
			$block .= "\n" . $company->country;
		}
		return $block;
	}

	private function getLetterBody()
	{
		global $langs;

		$file = DOL_DATA_ROOT . '/zfacturecourrier/corps_lettre.txt';
		if (dol_is_file($file)) {
			$content = file_get_contents($file);
			if (trim((string) $content) !== '') {
				return (string) $content;
			}
		}
		return $langs->transnoentities('ZFcDefaultBody');
	}

	private function markInvoiceMailed($object)
	{
		$date = dol_print_date(dol_now(), 'standard');

		$sql  = 'INSERT INTO ' . MAIN_DB_PREFIX . 'facture_extrafields (fk_object, zfc_courrierpdf, zfc_courrierdate)';
		$sql .= ' VALUES (' . ((int) $object->id) . ", 1, '" . $this->db->escape($date) . "')";
		$sql .= ' ON DUPLICATE KEY UPDATE zfc_courrierpdf = 1, zfc_courrierdate = VALUES(zfc_courrierdate)';

		$resql = $this->db->query($sql);
		if (!$resql) {
			dol_syslog('ActionsZFacturecourrier::markInvoiceMailed failed: ' . $this->db->lasterror(), LOG_WARNING);
		}
	}
}