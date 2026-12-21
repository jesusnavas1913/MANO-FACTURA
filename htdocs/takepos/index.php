<?php
/* Copyright (C) 2018	Andreu Bisquerra	<jove@bisquerra.com>
 * Copyright (C) 2019	Josep Lluís Amador	<joseplluis@lliuretic.cat>
 * Copyright (C) 2020	Thibault FOUCART	<support@ptibogxiv.net>
 * Copyright (C) 2024-2026	MDW				<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024-2025  Frédéric France         <frederic.france@free.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 *    \file       htdocs/takepos/index.php
 *    \ingroup    takepos
 *    \brief      Main TakePOS screen
 */

// if (! defined('NOREQUIREUSER')) 		define('NOREQUIREUSER','1'); 		// Not disabled cause need to load personalized language
// if (! defined('NOREQUIREDB')) 		define('NOREQUIREDB','1'); 			// Not disabled cause need to load personalized language
// if (! defined('NOREQUIRESOC')) 		define('NOREQUIRESOC','1');
// if (! defined('NOREQUIRETRAN')) 		define('NOREQUIRETRAN','1');

if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1');
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}

// Load Dolibarr environment
require '../main.inc.php'; // Load $user and permissions
/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Societe $mysoc
 * @var Translate $langs
 * @var User $user
 */
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formother.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/hookmanager.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';


$langs->loadLangs(array("bills", "orders", "commercial", "cashdesk", "receiptprinter", "banks"));

$place = (GETPOST('place', 'aZ09') ? GETPOST('place', 'aZ09') : 0); // $place is id of table for Bar or Restaurant or multiple sales
$action = GETPOST('action', 'aZ09');
$setterminal = GETPOSTINT('setterminal');
$setcurrency = GETPOST('setcurrency', 'aZ09');

$hookmanager->initHooks(array('takeposfrontend'));
if (empty($_SESSION["takeposterminal"])) {
	if (getDolGlobalInt('TAKEPOS_NUM_TERMINALS') == 1) {
		$_SESSION["takeposterminal"] = 1; // Use terminal 1 if there is only 1 terminal
	} elseif (!empty($_COOKIE["takeposterminal"])) {
		$_SESSION["takeposterminal"] = preg_replace('/[^a-zA-Z0-9_\-]/', '', $_COOKIE["takeposterminal"]); // Restore takeposterminal from previous session
	}
}

if ($setterminal > 0) {
	$_SESSION["takeposterminal"] = (int) $setterminal;
	dolSetCookie("takeposterminal", (string) $setterminal, -1); // takeposterminal var in a 1 year cookie
}

if ($setcurrency != "") {
	$_SESSION["takeposcustomercurrency"] = $setcurrency;
	// We will recalculate amount for foreign currency at next call of invoice.php when $_SESSION["takeposcustomercurrency"] differs from invoice->multicurrency_code.
}


$categorie = new Categorie($db);

$maxcategbydefaultforthisdevice = 12;
$maxproductbydefaultforthisdevice = 24;

$MAXCATEG = getDolGlobalInt('TAKEPOS_NB_MAXCATEG', $maxcategbydefaultforthisdevice);
$MAXPRODUCT = getDolGlobalInt('TAKEPOS_NB_MAXPRODUCT', $maxproductbydefaultforthisdevice);

$term = empty($_SESSION['takeposterminal']) ? 1 : $_SESSION['takeposterminal'];

$socid = getDolGlobalInt('CASHDESK_ID_THIRDPARTY' . $term);


/*
 $constforcompanyid = 'CASHDESK_ID_THIRDPARTY'.$_SESSION["takeposterminal"];
 $soc = new Societe($db);
 if ($invoice->socid > 0) $soc->fetch($invoice->socid);
 else $soc->fetch(getDolGlobalInt($constforcompanyid));
 */

// Security check
$result = restrictedArea($user, 'takepos', 0, '');



/*
 * View
 */

$form = new Form($db);

$disablejs = 0;
$disablehead = 0;
$arrayofjs = array('/takepos/js/jquery.colorbox-min.js'); // TODO It seems we don't need this
$arrayofcss = array('/takepos/css/pos.css.php', '/takepos/css/colorbox.css');

if (getDolGlobalInt('TAKEPOS_COLOR_THEME') == 1) {
	$arrayofcss[] =  '/takepos/css/colorful.css';
}


// Title
$title = 'TakePOS - Dolibarr '.DOL_VERSION;
if (getDolGlobalString('MAIN_APPLICATION_TITLE')) {
	$title = 'TakePOS - ' . getDolGlobalString('MAIN_APPLICATION_TITLE');
}
$head = '<meta name="apple-mobile-web-app-title" content="TakePOS"/>
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no"/>';

top_htmlhead($head, $title, $disablejs, $disablehead, $arrayofjs, $arrayofcss);


$categories = $categorie->get_full_arbo('product', getDolGlobalInt('TAKEPOS_ROOT_CATEGORY_ID'), 1);


// Search root category to know its level
//$conf->global->TAKEPOS_ROOT_CATEGORY_ID=0;
$levelofrootcategory = 0;
if (getDolGlobalInt('TAKEPOS_ROOT_CATEGORY_ID') > 0) {
	foreach ($categories as $key => $categorycursor) {
		// @phan-suppress-next-line PhanTypeInvalidDimOffset
		if ($categorycursor['id'] == getDolGlobalInt('TAKEPOS_ROOT_CATEGORY_ID')) {
			$levelofrootcategory = $categorycursor['level'];
			break;
		}
	}
}

$levelofmaincategories = $levelofrootcategory + 1;		// Main categories are categories just under the root categorie of POS products.

$maincategories = array();
$subcategories = array();
foreach ($categories as $key => $categorycursor) {
	if ($categorycursor['level'] == $levelofmaincategories) {
		$maincategories[$key] = $categorycursor;
	} elseif ($categorycursor['level'] > $levelofmaincategories) {
		$subcategories[$key] = $categorycursor;			// If category level 2 or 3 or ...
	}
}

$maincategories = dol_sort_array($maincategories, 'label');
$subcategories = dol_sort_array($subcategories, 'label');
?>
<?php
$keyCodeForEnter = '';
if (!empty($_SESSION['takeposterminal'])) {
	$keyCodeForEnter = getDolGlobalInt('CASHDESK_READER_KEYCODE_FOR_ENTER'.$_SESSION['takeposterminal']) > 0 ? getDolGlobalString('CASHDESK_READER_KEYCODE_FOR_ENTER'.$_SESSION['takeposterminal']) : '';
}
?>

<body class="bodytakepos" style="overflow: hidden;">

<script>
var categories = <?php echo json_encode($maincategories); ?>;
var subcategories = <?php echo json_encode($subcategories); ?>;

var currentcat;
var pageproducts=0;
var currentsubcategories=[];	// Subcategories of currentcat, shown before its products in the product grid
var pagecategories=0;
var pageactions=0;
var place="<?php echo $place; ?>";
var editaction="qty";
var editnumber="";
var invoiceid=0;
var search2_timer=null;

/*
var app = this;
app.hasKeyboard = false;
this.keyboardPress = function() {
	app.hasKeyboard = true;
	$(window).unbind("keyup", app.keyboardPress);
	localStorage.hasKeyboard = true;
	console.log("has keyboard!")
}
$(window).on("keyup", app.keyboardPress)
if(localStorage.hasKeyboard) {
	app.hasKeyboard = true;
	$(window).unbind("keyup", app.keyboardPress);
	console.log("has keyboard from localStorage")
}
*/

function ClearSearch(clearSearchResults) {
	console.log("ClearSearch");
	$("#search").val('');
	$("#qty").html("<?php echo $langs->trans("Qty"); ?>").removeClass('clicked');
	$("#price").html("<?php echo $langs->trans("Price"); ?>").removeClass('clicked');
	$("#reduction").html("<?php echo $langs->trans("LineDiscountShort"); ?>").removeClass('clicked');
	<?php if ($conf->browser->layout == 'classic') { ?>
	setFocusOnSearchField();
	<?php } ?>
	if (clearSearchResults) {
		$("#search").trigger('keyup');
	}
}

// Set the focus on search field but only on desktop. On tablet or smartphone, we don't to avoid to have the keyboard open automatically
function setFocusOnSearchField() {
	console.log("Call setFocusOnSearchField in page index.php");
	<?php if ($conf->browser->layout == 'classic') { ?>
		console.log("has keyboard from localStorage, so we can force focus on search field");
		$("#search").focus();
	<?php } ?>
}

function PrintCategories(first) {
	console.log("PrintCategories");
	for (i = 0; i < <?php echo($MAXCATEG - 2); ?>; i++) {
		if (typeof (categories[parseInt(i)+parseInt(first)]) == "undefined")
		{
			$("#catdivdesc"+i).hide();
			$("#catdesc"+i).text("");
			$("#catimg"+i).attr("src","genimg/empty.png");
			$("#catwatermark"+i).hide();
			$("#catdiv"+i).attr('class', 'wrapper divempty');
			continue;
		}
		$("#catdivdesc"+i).show();
		<?php
		if (getDolGlobalString('TAKEPOS_SHOW_CATEGORY_DESCRIPTION') == 1) { ?>
			$("#catdesc"+i).html(categories[parseInt(i)+parseInt(first)]['label'].bold() + ' - ' + categories[parseInt(i)+parseInt(first)]['description']);
		<?php } else { ?>
			$("#catdesc"+i).text(categories[parseInt(i)+parseInt(first)]['label']);
		<?php }	?>
		$("#catimg"+i).attr("src","genimg/index.php?query=cat&id="+categories[parseInt(i)+parseInt(first)]['rowid']);
		$("#catdiv"+i).data("rowid",categories[parseInt(i)+parseInt(first)]['rowid']);
		$("#catdiv"+i).attr("data-rowid",categories[parseInt(i)+parseInt(first)]['rowid']);
		$("#catdiv"+i).attr('class', 'wrapper');
		$("#catwatermark"+i).show();
	}
}

function MoreCategories(moreorless) {
	console.log("MoreCategories moreorless="+moreorless+" pagecategories="+pagecategories);
	if (moreorless == "more") {
		$('#catimg15').animate({opacity: '0.5'}, 1);
		$('#catimg15').animate({opacity: '1'}, 100);
		pagecategories=pagecategories+1;
	}
	if (moreorless == "less") {
		$('#catimg14').animate({opacity: '0.5'}, 1);
		$('#catimg14').animate({opacity: '1'}, 100);
		if (pagecategories==0) return; //Return if no less pages
		pagecategories=pagecategories-1;
	}
	if (typeof (categories[<?php echo($MAXCATEG - 2); ?> * pagecategories] && moreorless == "more") == "undefined") { // Return if no more pages
		pagecategories=pagecategories-1;
		return;
	}

	for (i = 0; i < <?php echo($MAXCATEG - 2); ?>; i++) {
		if (typeof (categories[i+(<?php echo($MAXCATEG - 2); ?> * pagecategories)]) == "undefined") {
			// complete with empty record
			console.log("complete with empty record");
			$("#catdivdesc"+i).hide();
			$("#catdesc"+i).text("");
			$("#catimg"+i).attr("src","genimg/empty.png");
			$("#catwatermark"+i).hide();
			continue;
		}
		$("#catdivdesc"+i).show();
		<?php
		if (getDolGlobalString('TAKEPOS_SHOW_CATEGORY_DESCRIPTION') == 1) { ?>
			$("#catdesc"+i).html(categories[i+(<?php echo($MAXCATEG - 2); ?> * pagecategories)]['label'].bold() + ' - ' + categories[i+(<?php echo($MAXCATEG - 2); ?> * pagecategories)]['description']);
		<?php } else { ?>
			$("#catdesc"+i).text(categories[i+(<?php echo($MAXCATEG - 2); ?> * pagecategories)]['label']);
		<?php } ?>
		$("#catimg"+i).attr("src","genimg/index.php?query=cat&id="+categories[i+(<?php echo($MAXCATEG - 2); ?> * pagecategories)]['rowid']);
		$("#catdiv"+i).data("rowid",categories[i+(<?php echo($MAXCATEG - 2); ?> * pagecategories)]['rowid']);
		$("#catdiv"+i).attr("data-rowid",categories[i+(<?php echo($MAXCATEG - 2); ?> * pagecategories)]['rowid']);
		$("#catwatermark"+i).show();
	}

	ClearSearch(false);
}

// Show a subcategory into the tile ishow of the product grid
function PrintSubCategory(ishow, val) {
	$("#prodivdesc"+ishow).show();
	<?php if (getDolGlobalString('TAKEPOS_SHOW_CATEGORY_DESCRIPTION') == 1) { ?>
		$("#prodesc"+ishow).html(val.label.bold() + ' - ' + val.description);
	   $("#probutton"+ishow).html(val.label);
	<?php } else { ?>
		$("#prodesc"+ishow).text(val.label);
	  $("#probutton"+ishow).text(val.label);
	<?php } ?>
	$("#probutton"+ishow).show();
	$("#proprice"+ishow).attr("class", "hidden");
	$("#proprice"+ishow).html("");
	$("#proimg"+ishow).attr("src","genimg/index.php?query=cat&id="+val.rowid);
	$("#prodiv"+ishow).data("rowid",val.rowid);
	$("#prodiv"+ishow).attr("data-rowid",val.rowid);
	$("#prodiv"+ishow).data("iscat", 1);
	$("#prodiv"+ishow).attr("data-iscat", 1);
	$("#prodiv"+ishow).removeClass("divempty");
	$("#prowatermark"+ishow).show();
}

// LoadProducts
function LoadProducts(position, issubcat) {
	console.log("LoadProducts position="+position+" issubcat="+issubcat);
	var maxproduct = <?php echo (int) ($MAXPRODUCT - 2); ?>;

	if (position == "supplements") {
		currentcat = "supplements";

		if (subcategories.count == 0) {
			alert("No product found into categories level 2 or more");
		}
	} else {
		$('#catimg'+position).animate({opacity: '0.5'}, 1);
		$('#catimg'+position).animate({opacity: '1'}, 100);
		if (issubcat == true) {
			currentcat = $('#prodiv'+position).data('rowid');
		} else {
			console.log('#catdiv'+position);
			currentcat = $('#catdiv'+position).data('rowid');
			console.log("currentcat="+currentcat);
		}
	}
	if (currentcat == undefined) {
		return;
	}
	pageproducts=0;
	ishow=0; //product to show counter

	currentsubcategories = [];
	if (currentcat != "supplements") {
		console.log("Loop on each category level 2 or more");
		jQuery.each(subcategories, function(i, val) {
			if (currentcat == val.fk_parent) {
				currentsubcategories.push(val);
			}
		});
	}
	// Show the first subcategories, the next ones are shown by MoreProducts()
	while (ishow < currentsubcategories.length && ishow < maxproduct) {
		PrintSubCategory(ishow, currentsubcategories[ishow]);
		ishow++;
	}

	idata=0; //product data counter
	var limit = 0;
	if (maxproduct >= 1) {
		limit = maxproduct - 1;
	}

	// Get socid
	let socid = jQuery('#thirdpartyid').val();
	if ((socid === undefined || socid === "") && parseInt("<?php echo dol_escape_js($socid) ?>") > 0) {
		socid = parseInt("<?php echo dol_escape_js($socid); ?>");
	}

	// Only show products for sale (tosell=1)
	$.getJSON('<?php echo DOL_URL_ROOT ?>/takepos/ajax/ajax.php?action=getProducts&token=<?php echo currentToken();?>&thirdpartyid=' + socid + '&category='+currentcat+'&tosell=1&limit='+limit+'&offset=0', function(data) {
		/* Fill thumbs from ishow to end max of products with products loaded into data array */
		console.log("Call ajax.php (in LoadProducts) to get Products of category "+currentcat+" then loop on result to fill image thumbs");
		console.log("Found "+data.length+" record");

		if (data.length == 0 && currentcat == "supplements") {
			alert("No supplements found into the supplement category. Check the module setup and your product categories.");
		}

		while (ishow < maxproduct) {
			console.log("ishow"+ishow+" idata="+idata);
			console.log(data[idata]);

			if (typeof (data[idata]) == "undefined") {
				<?php if (!getDolGlobalString('TAKEPOS_HIDE_PRODUCT_IMAGES')) {
					echo '$("#prodivdesc"+ishow).hide();';
					echo '$("#prodesc"+ishow).text("");';
					echo '$("#proimg"+ishow).attr("title","");';
					echo '$("#proimg"+ishow).attr("src","genimg/empty.png");';
				} else {
					echo '$("#probutton"+ishow).hide();';
					echo '$("#probutton"+ishow).text("");';
				}?>
				$("#proprice"+ishow).attr("class", "hidden");
				$("#proprice"+ishow).html("");

				$("#prodiv"+ishow).data("rowid","");
				$("#prodiv"+ishow).attr("data-rowid","");

				$("#prodiv"+ishow).data("iscat","0");
				$("#prodiv"+ishow).attr("data-iscat","0");

				$("#prodiv"+ishow).attr("class","wrapper2 divempty");
			} else  {
				<?php
					$titlestring = "'".dol_escape_js($langs->transnoentities('Ref').': ')."' + data[idata]['ref']";
				$titlestring .= " + ' - ".dol_escape_js($langs->trans("Barcode").': ')."' + data[idata]['barcode']";
				?>
				var titlestring = <?php echo $titlestring; ?>;
				<?php if (!getDolGlobalString('TAKEPOS_HIDE_PRODUCT_IMAGES')) {
					echo '$("#prodivdesc"+ishow).show();';
					if (getDolGlobalInt('TAKEPOS_SHOW_PRODUCT_REFERENCE') == 1) {
						echo '$("#prodesc"+ishow).html(data[parseInt(idata)][\'ref\'].bold() + \' - \' + data[parseInt(idata)][\'label\']);';
					} elseif (getDolGlobalInt('TAKEPOS_SHOW_PRODUCT_REFERENCE') == 2) {
						echo '$("#prodesc"+ishow).html(data[parseInt(idata)][\'ref\'].bold());';
					} else {
						echo '$("#prodesc"+ishow).html(data[parseInt(idata)][\'label\']);';
					}
					echo '$("#proimg"+ishow).attr("title", titlestring);';
					echo '$("#proimg"+ishow).attr("src", "genimg/index.php?query=pro&id="+data[idata][\'id\']);';
				} else {
					echo '$("#probutton"+ishow).show();';
					echo '$("#probutton"+ishow).html(data[parseInt(idata)][\'label\']);';
				}
				?>
				if (data[parseInt(idata)]['price_formated']) {
					$("#proprice" + ishow).attr("class", "productprice");
					<?php
					if (getDolGlobalInt('TAKEPOS_CHANGE_PRICE_HT')) {
						?>
						$("#proprice" + ishow).html(data[parseInt(idata)]['price_formated']);
						<?php
					} else {
						?>
						$("#proprice" + ishow).html(data[parseInt(idata)]['price_ttc_formated']);
						<?php
					}
					?>
				}
				console.log("#prodiv"+ishow+".data(rowid)="+data[idata]['id']);

				$("#prodiv"+ishow).data("rowid", data[idata]['id']);
				$("#prodiv"+ishow).attr("data-rowid", data[idata]['id']);
				console.log($('#prodiv4').data('rowid'));

				$("#prodiv"+ishow).data("iscat", 0);
				$("#prodiv"+ishow).attr("data-iscat", 0);

				$("#prodiv"+ishow).attr("class","wrapper2");

				<?php
				// Add js from hooks
				$parameters = array();
				$parameters['caller'] = 'loadProducts';
				$hookmanager->executeHooks('completeJSProductDisplay', $parameters);
				print $hookmanager->resPrint;
				?>
			}
			$("#prowatermark"+ishow).hide();
			ishow++; //Next product to show after print data product
			idata++; //Next data every time
		}
	});

	ClearSearch(false);
}

function MoreProducts(moreorless) {
	console.log("MoreProducts");

	if ($('#search_pagination').val() != '') {
		return Search2('<?php echo(isset($keyCodeForEnter) ? $keyCodeForEnter : ''); ?>', moreorless);
	}

	var maxproduct = <?php echo($MAXPRODUCT - 2); ?>;

	if (moreorless=="more"){
		$('#proimg31').animate({opacity: '0.5'}, 1);
		$('#proimg31').animate({opacity: '1'}, 100);
		pageproducts=pageproducts+1;
	}
	if (moreorless=="less"){
		$('#proimg30').animate({opacity: '0.5'}, 1);
		$('#proimg30').animate({opacity: '1'}, 100);
		if (pageproducts==0) return; //Return if no less pages
		pageproducts=pageproducts-1;
	}

	ishow=0; //product to show counter
	idata=0; //product data counter
	var limit = 0;
	if (maxproduct >= 1) {
		limit = maxproduct-1;
	}

	// The grid shows the subcategories of currentcat first, then its products
	var first = maxproduct * pageproducts;	// Rank of the first tile of the page into the list of subcategories then products
	var offset = Math.max(0, first - currentsubcategories.length);

	// Get socid
	let socid = jQuery('#thirdpartyid').val();
	if ((socid === undefined || socid === "") && parseInt("<?php echo dol_escape_js($socid) ?>") > 0) {
		socid = parseInt("<?php echo dol_escape_js($socid); ?>");
	}

	// Only show products for sale (tosell=1)
	$.getJSON('<?php echo DOL_URL_ROOT ?>/takepos/ajax/ajax.php?action=getProducts&token=<?php echo currentToken();?>&thirdpartyid=' + socid + '&category='+currentcat+'&tosell=1&limit='+limit+'&offset='+offset, function(data) {
		console.log("Call ajax.php (in MoreProducts) to get Products of category "+currentcat);

		if (typeof (data[0]) == "undefined" && first >= currentsubcategories.length && moreorless=="more"){ // Return if no more pages
			pageproducts=pageproducts-1;
			return;
		}

		while (ishow < maxproduct && first + ishow < currentsubcategories.length) {
			PrintSubCategory(ishow, currentsubcategories[first + ishow]);
			ishow++;
		}

		while (ishow < maxproduct) {
			if (typeof (data[idata]) == "undefined") {
				$("#prodivdesc"+ishow).hide();
				$("#prodesc"+ishow).text("");
				$("#probutton"+ishow).text("");
				$("#probutton"+ishow).hide();
				$("#proprice"+ishow).attr("class", "");
				$("#proprice"+ishow).html("");
				$("#proimg"+ishow).attr("src","genimg/empty.png");
				$("#prodiv"+ishow).data("rowid","");
				$("#prodiv"+ishow).attr("data-rowid","");
				$("#prodiv"+ishow).data("iscat",0);
				$("#prodiv"+ishow).attr("data-iscat",0);
			} else {
				$("#prodivdesc"+ishow).show();
				<?php if (getDolGlobalInt('TAKEPOS_SHOW_PRODUCT_REFERENCE') == 1) { ?>
					$("#prodesc"+ishow).html(data[parseInt(idata)]['ref'].bold() + ' - ' + data[parseInt(idata)]['label']);
				<?php } elseif (getDolGlobalInt('TAKEPOS_SHOW_PRODUCT_REFERENCE') == 2) { ?>
					$("#prodesc"+ishow).html(data[parseInt(idata)]['ref'].bold());
				<?php } else { ?>
					$("#prodesc"+ishow).html(data[parseInt(idata)]['label']);
				<?php } ?>
				$("#probutton"+ishow).html(data[parseInt(idata)]['label']);
				$("#probutton"+ishow).show();
				if (data[parseInt(idata)]['price_formated']) {
					$("#proprice" + ishow).attr("class", "productprice");
					<?php
					if (getDolGlobalInt('TAKEPOS_CHANGE_PRICE_HT')) {
						?>
						$("#proprice" + ishow).html(data[parseInt(idata)]['price_formated']);
						<?php
					} else {
						?>
						$("#proprice" + ishow).html(data[parseInt(idata)]['price_ttc_formated']);
						<?php
					}
					?>
				}
				$("#proimg"+ishow).attr("src","genimg/index.php?query=pro&id="+data[idata]['id']);
				$("#prodiv"+ishow).data("rowid",data[idata]['id']);
				$("#prodiv"+ishow).attr("data-rowid",data[idata]['id']);
				$("#prodiv"+ishow).data("iscat",0);
				$("#prodiv"+ishow).attr("data-iscat",0);
			}
			$("#prowatermark"+ishow).hide();
			ishow++; //Next product to show after print data product
			idata++; //Next data every time
		}
	});

	ClearSearch(false);
}

function ClickProduct(position, qty = 1, qty_std = 0) {
	console.log("ClickProduct at position"+position);
	if ($('#invoiceid').val() == "") {
		invoiceid = $('#invoiceid').val();
		Refresh();
	}
	$('#proimg'+position).animate({opacity: '0.5'}, 1);
	$('#proimg'+position).animate({opacity: '1'}, 100);
	if ($('#prodiv'+position).data('iscat') == 1){
		console.log("Click on a category at position "+position);
		LoadProducts(position, true);
	}
	else{
		invoiceid = $("#invoiceid").val();
		idproduct=$('#prodiv'+position).data('rowid');
		console.log("Click on product at position "+position+" for idproduct "+idproduct+", qty="+qty+" invoiceid="+invoiceid);
		if (idproduct == "") {
			return;
		}

		addInvoiceLine = function(qty, qty_std_inner = 0) {
			// Call page invoice.php to generate the section with product lines
			  $("#poslines").load("invoice.php?action=addline&token=<?php echo currentToken(); ?>&place="+place+"&idproduct="+idproduct+"&selectedline="+selectedline+"&qty="+qty+"&invoiceid="+invoiceid+(qty_std_inner ? '&qty_std=1' : ''), function() {
				idproduct = "";
				<?php if (getDolGlobalString('TAKEPOS_CUSTOMER_DISPLAY')) {
					echo "CustomerDisplay();";
				}?>
			});
		};

		// call WeighingScale() if product is a product that need to measure weight
		<?php if (getDolGlobalString('TAKEPOS_WEIGHING_SCALE')) { ?>
			if ($('#prodiv'+position).data('unit') == 2) {
				WeighingScale(addInvoiceLine);
			} else {
				addInvoiceLine(qty, qty_std);
			}
		<?php } else { ?>
			addInvoiceLine(qty, qty_std);
		<?php } ?>
	}

	ClearSearch(false);
}

function ChangeThirdparty(idcustomer) {
	 console.log("ChangeThirdparty");
		// Call page list.php to change customer
		$("#poslines").load("<?php echo DOL_URL_ROOT ?>/societe/list.php?action=change&token=<?php echo currentToken();?>&type=t&contextpage=poslist&idcustomer="+idcustomer+"&place="+place+"", function() {
		});

	ClearSearch(false);
}

function deleteline() {
	invoiceid = $("#invoiceid").val();
	console.log("Delete line invoiceid="+invoiceid);
	$("#poslines").load("invoice.php?action=deleteline&token=<?php echo currentToken(); ?>&place="+place+"&idline="+selectedline+"&invoiceid="+invoiceid, function() {
		//$('#poslines').scrollTop($('#poslines')[0].scrollHeight);
	});
	ClearSearch(false);
}

function Customer() {
	console.log("Open box to select the thirdparty place="+place);
	$.colorbox({href:"../societe/list.php?type=t&contextpage=poslist&nomassaction=1&place="+place, width:"90%", height:"80%", transition:"none", iframe:"true", title:"<?php echo $langs->trans("Customer"); ?>"});
}

function Contact() {
	console.log("Open box to select the contact place="+place);
	$.colorbox({href:"../contact/list.php?type=c&contextpage=poslist&nomassaction=1&place="+place, width:"90%", height:"80%", transition:"none", iframe:"true", title:"<?php echo $langs->trans("Contact"); ?>"});
}

function History()
{
	console.log("Open box to select the history");
	$.colorbox({href:"../compta/facture/list.php?contextpage=poslist&search_module_source=takepos", width:"90%", height:"80%", transition:"none", iframe:"true", title:"<?php echo $langs->trans("History"); ?>"});
}

function Reduction() {
	invoiceid = $("#invoiceid").val();
	console.log("Open popup to enter reduction on invoiceid="+invoiceid);
	$.colorbox({href:"reduction.php?place="+place+"&invoiceid="+invoiceid, width:"80%", height:"90%", transition:"none", iframe:"true", title:""});
}

var closeBillParams="";
function CloseBill() {
	<?php
	$parameters = array();
	$reshook = $hookmanager->executeHooks('paramsForCloseBill', $parameters, $obj, $action);
	if (getDolGlobalString('TAKEPOS_FORBID_SALES_TO_DEFAULT_CUSTOMER')) {
		echo "customerAnchorTag = document.querySelector('a[id=\"customer\"]'); ";
		echo "if (customerAnchorTag && customerAnchorTag.innerText.trim() === '".dol_escape_js($langs->transnoentitiesnoconv("Customer"))."') { ";
		echo "alert('".dol_escape_js($langs->transnoentitiesnoconv("NoClientErrorMessage"))."'); ";
		echo "return; } \n";
	}
	?>
	invoiceid = $("#invoiceid").val();
	console.log("Open popup to enter payment on invoiceid="+invoiceid);
	<?php if (getDolGlobalInt("TAKEPOS_NO_GENERIC_THIRDPARTY")) { ?>
		if ($("#idcustomer").val() == "") {
			alert("<?php echo dol_escape_js($langs->transnoentitiesnoconv('TakePosCustomerMandatory'), 2); ?>");
			<?php if (getDolGlobalString('TAKEPOS_CHOOSE_CONTACT')) { ?>
				Contact();
			<?php } else { ?>
				Customer();
			<?php } ?>
			return;
		}
	<?php }	?>
	<?php
	$alternative_payurl = getDolGlobalString('TAKEPOS_ALTERNATIVE_PAYMENT_SCREEN');
	if (empty($alternative_payurl)) {
		$payurl = "pay.php";
	} else {
		$payurl = dol_buildpath($alternative_payurl, 1);
	}
	?>
	$.colorbox({href:"<?php echo $payurl; ?>?place="+place+"&invoiceid="+invoiceid+closeBillParams, width:"80%", height:"90%", transition:"none", iframe:"true", title:""});
}

function Split() {
	invoiceid = $("#invoiceid").val();
	console.log("Open popup to split on invoiceid="+invoiceid);
	$.colorbox({href:"split.php?place="+place+"&invoiceid="+invoiceid, width:"80%", height:"90%", transition:"none", iframe:"true", title:""});
}

function Floors() {
	console.log("Open box to select floor place="+place);
	$.colorbox({href:"floors.php?place="+place, width:"90%", height:"90%", transition:"none", iframe:"true", title:"<?php echo $langs->trans("Floors"); ?>"});
}

function FreeZone() {
	invoiceid = $("#invoiceid").val();
	console.log("Open box to enter a free product on invoiceid="+invoiceid);
	$.colorbox({href:"freezone.php?action=freezone&token=<?php echo newToken(); ?>&place="+place+"&invoiceid="+invoiceid, width:"80%", height:"40%", transition:"none", iframe:"true", title:"<?php echo $langs->trans("FreeZone"); ?>"});
}

function TakeposOrderNotes() {
	console.log("Open box to order notes");
	ModalBox('ModalNote');
	$("#textinput").focus();
}

function Refresh() {
	console.log("Refresh by reloading place="+place+" invoiceid="+invoiceid);
	$("#poslines").load("invoice.php?place="+place+"&invoiceid="+invoiceid, function() {
		//$('#poslines').scrollTop($('#poslines')[0].scrollHeight);
	});
}

function New() {
	// If we go here,it means $conf->global->TAKEPOS_BAR_RESTAURANT is not defined
	invoiceid = $("#invoiceid").val();		// This is a hidden field added by invoice.php

	console.log("New with place = <?php echo $place; ?>, js place="+place+", invoiceid="+invoiceid);

	if (invoiceid == '') {
		$("#poslines").load("invoice.php?action=delete&token=<?php echo currentToken(); ?>&place=" + place, function () {
			//$('#poslines').scrollTop($('#poslines')[0].scrollHeight);
		});

		ClearSearch(false);
		$("#idcustomer").val("");
		return;
	}

	$.getJSON('<?php echo DOL_URL_ROOT ?>/takepos/ajax/ajax.php?action=getInvoice&token=<?php echo currentToken();?>&id='+invoiceid, function(data) {
		var r;

		if (parseInt(data['paye']) === 1) {
			r = true;
		} else {
			r = confirm('<?php echo($place > 0 ? $langs->transnoentitiesnoconv("ConfirmDeletionOfThisPOSSale") : $langs->transnoentitiesnoconv("ConfirmDiscardOfThisPOSSale")); ?>');
		}

		if (r == true) {
			// Reload section with invoice lines
			$("#poslines").load("invoice.php?action=delete&token=<?php echo currentToken(); ?>&place=" + place, function () {
				//$('#poslines').scrollTop($('#poslines')[0].scrollHeight);
			});

			ClearSearch(false);
			$("#idcustomer").val("");
		}
	});
}
/**
 * Search products
 *
 * @param   keyCodeForEnter     Key code for "enter" or '' if not
 * @param   moreorless          "more" or "less"
 * return   void
 */
function Search2(keyCodeForEnter, moreorless) {
	var eventKeyCode = null;

	if (window.event && window.event.keyCode) {
		eventKeyCode = window.event.keyCode;
	}
	if (eventKeyCode === null && keyCodeForEnter !== '') {
		// No key code available, exit early if a key code is required
		return;
	}

	console.log("Search2 Call ajax search to replace products keyCodeForEnter="+keyCodeForEnter+", eventKeyCode="+eventKeyCode);

	var search_term  = $('#search').val();
	var search_start = 0;
	var search_limit = <?php echo $MAXPRODUCT - 2; ?>;
	if (moreorless != null) {
		search_term = $('#search_pagination').val();
		search_start = $('#search_start_'+moreorless).val();
	}

	console.log("search_term="+search_term);

	if (search_term == '') {
		$("[id^=prowatermark]").html("");
		$("[id^=prodesc]").text("");
		$("[id^=probutton]").text("");
		$("[id^=probutton]").hide();
		$("[id^=proprice]").attr("class", "hidden");
		$("[id^=proprice]").html("");
		$("[id^=proimg]").attr("src", "genimg/empty.png");
		$("[id^=prodiv]").data("rowid", "");
		$("[id^=prodiv]").attr("data-rowid", "");
		return;
	}

	var search = false;
	if (keyCodeForEnter == '' || eventKeyCode == keyCodeForEnter) {
		search = true;
	}

	if (search === true) {
		// if a timer has been already started (search2_timer is a global js variable), we cancel it now
		// we click onto another key, we will restart another timer just after
		if (search2_timer) {
			clearTimeout(search2_timer);
		}

		// temporization time to give time to type
		search2_timer = setTimeout(function(){
			pageproducts = 0;
			jQuery(".wrapper2 .catwatermark").hide();
			var nbsearchresults = 0;

			// Only show products for sale (tosell=1)
			let socid = jQuery('#thirdpartyid').val();
			if ((socid === undefined || socid === "") && parseInt("<?php echo dol_escape_js($socid) ?>") > 0) {
				socid = parseInt("<?php echo dol_escape_js($socid); ?>");
			}

			$.getJSON('<?php echo DOL_URL_ROOT ?>/takepos/ajax/ajax.php?action=search&token=<?php echo currentToken();?>&search_term=' + encodeURIComponent(search_term) + '&thirdpartyid=' + socid + '&search_start=' + search_start + '&search_limit=' + search_limit, function (data) {
				for (i = 0; i < <?php echo($MAXPRODUCT - 2); ?>; i++) {	// the last 2 slots are the pager arrows, not product slots
					if (typeof (data[i]) == "undefined") {
						$("#prowatermark" + i).html("");
						$("#prodesc" + i).text("");
						$("#probutton" + i).text("");
						$("#probutton" + i).hide();
						$("#proprice" + i).attr("class", "hidden");
						$("#proprice" + i).html("");
						$("#proimg" + i).attr("src", "genimg/empty.png");
						$("#prodiv" + i).data("rowid", "");
						$("#prodiv" + i).attr("data-rowid", "");
						continue;
					}
					<?php
					$titlestring = "'".dol_escape_js($langs->transnoentities('Ref').': ')."' + data[i]['ref']";
					$titlestring .= " + ' - ".dol_escape_js($langs->trans("Barcode").': ')."' + data[i]['barcode']";
					?>
					var titlestring = <?php echo $titlestring; ?>;
					<?php if (getDolGlobalInt('TAKEPOS_SHOW_PRODUCT_REFERENCE') == 1) { ?>
						$("#prodesc" + i).html(data[i]['ref'].bold() + ' - ' + data[i]['label']);
					<?php } elseif (getDolGlobalInt('TAKEPOS_SHOW_PRODUCT_REFERENCE') == 2) { ?>
						$("#prodesc" + i).html(data[i]['ref'].bold());
					<?php } else { ?>
						$("#prodesc" + i).html(data[i]['label']);
					<?php } ?>
					$("#prodivdesc" + i).show();
					$("#probutton" + i).html(data[i]['label']);
					$("#probutton" + i).show();
					if (data[i]['price_formated']) {
						$("#proprice" + i).attr("class", "productprice");
						<?php
						if (getDolGlobalInt('TAKEPOS_CHANGE_PRICE_HT')) {
							?>
							$("#proprice" + i).html(data[i]['price_formated']);
							<?php
						} else {
							?>
							$("#proprice" + i).html(data[i]['price_ttc_formated']);
							<?php
						}
						?>
					}
					$("#proimg" + i).attr("title", titlestring);
					if( undefined !== data[i]['img']) {
						$("#proimg" + i).attr("src", data[i]['img']);
					}
					else {
						$("#proimg" + i).attr("src", "genimg/index.php?query=pro&id=" + data[i]['rowid']);
					}
					$("#prodiv" + i).data("rowid", data[i]['rowid']);
					$("#prodiv" + i).attr("data-rowid", data[i]['rowid']);
					$("#prodiv" + i).data("iscat", 0);
					$("#prodiv" + i).attr("data-iscat", 0);

					<?php
					// Add js from hooks
					$parameters = array();
					$parameters['caller'] = 'search2';
					$hookmanager->executeHooks('completeJSProductDisplay', $parameters);
					print $hookmanager->resPrint;
					?>

					nbsearchresults++;
				}
			}).always(function (data) {
				// If there is only 1 answer
				if ($('#search').val().length > 0 && data.length == 1) {
					console.log($('#search').val()+' - '+data[0]['barcode']);
					if ($('#search').val() == data[0]['barcode'] && 'thirdparty' == data[0]['object']) {
						console.log("There is only 1 answer with barcode matching the search, so we change the thirdparty "+data[0]['rowid']);
						ChangeThirdparty(data[0]['rowid']);
					}
					else if ('product' == data[0]['object'] && $('#search').val() == data[0]['barcode']) {
						console.log("There is only 1 answer and we found search on a barcode, so we add the product in basket, qty="+data[0]['qty']);
						ClickProduct(0, data[0]['qty'], 1);
					}
				}
				if (eventKeyCode == keyCodeForEnter){
					if (data.length == 0) {
						$('#search').val('<?php
						$langs->load('errors');
						echo dol_escape_js($langs->transnoentitiesnoconv("ErrorRecordNotFoundShort"));
						?> ('+search_term+')');
						$('#search').select();
					}
					else ClearSearch(false);
				}
				// memorize search_term and start for pagination
				$("#search_pagination").val($("#search").val());
				if (search_start == 0) {
					$("#prodiv<?php echo $MAXPRODUCT - 2; ?> span").hide();
				}
				else {
					$("#prodiv<?php echo $MAXPRODUCT - 2; ?> span").show();
					var search_start_less = Math.max(0, parseInt(search_start) - parseInt(<?php echo $MAXPRODUCT - 2;?>));
					$("#search_start_less").val(search_start_less);
				}
				if (nbsearchresults != <?php echo $MAXPRODUCT - 2; ?>) {
					$("#prodiv<?php echo $MAXPRODUCT - 1; ?> span").hide();
				}
				else {
					$("#prodiv<?php echo $MAXPRODUCT - 1; ?> span").show();
					var search_start_more = parseInt(search_start) + parseInt(<?php echo $MAXPRODUCT - 2;?>);
					$("#search_start_more").val(search_start_more);
				}
			});
		}, 500); // 500ms delay
	}

}

/* Function called on an action into the PAD */
function Edit(number) {
	console.log("We click on PAD on key="+number);

	if (typeof(selectedtext) == "undefined") {
		return;	// We click on an action on the number pad but there is no line selected
	}

	var text=selectedtext+"<br> ";


	if (number=='c') {
		editnumber='';
		Refresh();
		$("#qty").html("<?php echo $langs->trans("Qty"); ?>").removeClass('clicked');
		$("#price").html("<?php echo $langs->trans("Price"); ?>").removeClass('clicked');
		$("#reduction").html("<?php echo $langs->trans("LineDiscountShort"); ?>").removeClass('clicked');
		return;
	} else if (number=='qty') {
		if (editaction=='qty' && editnumber != '') {
			$("#poslines").load("invoice.php?action=updateqty&token=<?php echo currentToken(); ?>&place="+place+"&idline="+selectedline+"&number="+editnumber, function() {
				editnumber="";
				//$('#poslines').scrollTop($('#poslines')[0].scrollHeight);
				$("#qty").html("<?php echo $langs->trans("Qty"); ?>").removeClass('clicked');
			});

			setFocusOnSearchField();
			return;
		}
		else {
			editaction="qty";
		}
	} else if (number=='p') {
		if (editaction=='p' && editnumber!="") {
			$("#poslines").load("invoice.php?action=updateprice&token=<?php echo currentToken(); ?>&place="+place+"&idline="+selectedline+"&number="+editnumber, function() {
				editnumber="";
				//$('#poslines').scrollTop($('#poslines')[0].scrollHeight);
				$("#price").html("<?php echo $langs->trans("Price"); ?>").removeClass('clicked');
			});

			ClearSearch(false);
			return;
		}
		else {
			editaction="p";
		}
	} else if (number=='r') {
		if (editaction=='r' && editnumber!="") {
			$("#poslines").load("invoice.php?action=updatereduction&token=<?php echo currentToken(); ?>&place="+place+"&idline="+selectedline+"&number="+editnumber, function() {
				editnumber="";
				//$('#poslines').scrollTop($('#poslines')[0].scrollHeight);
				$("#reduction").html("<?php echo $langs->trans("LineDiscountShort"); ?>").removeClass('clicked');
			});

			ClearSearch(false);
			return;
		}
		else {
			editaction="r";
		}
	}
	else {
		editnumber=editnumber+number;
	}
	if (editaction=='qty'){
		text=text+"<?php echo $langs->trans("Modify")." -> ".$langs->trans("Qty").": "; ?>";
		$("#qty").html("OK").addClass("clicked");
		$("#price").html("<?php echo $langs->trans("Price"); ?>").removeClass('clicked');
		$("#reduction").html("<?php echo $langs->trans("LineDiscountShort"); ?>").removeClass('clicked');
	}
	if (editaction=='p'){
		text=text+"<?php echo $langs->trans("Modify")." -> ".$langs->trans("Price").": "; ?>";
		$("#qty").html("<?php echo $langs->trans("Qty"); ?>").removeClass('clicked');
		$("#price").html("OK").addClass("clicked");
		$("#reduction").html("<?php echo $langs->trans("LineDiscountShort"); ?>").removeClass('clicked');
	}
	if (editaction=='r'){
		text=text+"<?php echo $langs->trans("Modify")." -> ".$langs->trans("LineDiscountShort").": "; ?>";
		$("#qty").html("<?php echo $langs->trans("Qty"); ?>").removeClass('clicked');
		$("#price").html("<?php echo $langs->trans("Price"); ?>").removeClass('clicked');
		$("#reduction").html("OK").addClass("clicked");
	}
	$('#'+selectedline).find("td:first").html(text+editnumber);
}


function TakeposPrintingOrder(){
	console.log("TakeposPrintingOrder output invoice to print order");
	$("#poslines").load("invoice.php?action=order&token=<?php echo currentToken();?>&place="+place, function() {
		//$('#poslines').scrollTop($('#poslines')[0].scrollHeight);
	});
}

function TakeposPrintingTemp(){
	console.log("TakeposPrintingTemp");
	$("#poslines").load("invoice.php?action=temp&token=<?php echo currentToken();?>&place="+place, function() {
		//$('#poslines').scrollTop($('#poslines')[0].scrollHeight);
	});
}

function OpenDrawer(){
	console.log("OpenDrawer call ajax url http://<?php print getDolGlobalString('TAKEPOS_PRINT_SERVER'); ?>:8111/print");
	$.ajax({
		type: "POST",
		data: { token: 'notrequired' },
		<?php
		if (getDolGlobalString('TAKEPOS_PRINT_SERVER') && filter_var($conf->global->TAKEPOS_PRINT_SERVER, FILTER_VALIDATE_URL) == true) {
			echo "url: '".getDolGlobalString('TAKEPOS_PRINT_SERVER', 'localhost')."/printer/drawer.php',";
		} else {
			echo "url: 'http://".getDolGlobalString('TAKEPOS_PRINT_SERVER', 'localhost').":8111/print',";
		}
		?>
		data: "opendrawer"
	});
}

/* Click on button to open drawer */
function DolibarrOpenDrawer() {
	console.log("DolibarrOpenDrawer call ajax url /takepos/ajax/ajax.php?action=opendrawer&token=<?php echo currentToken();?>&term=<?php print urlencode(empty($_SESSION["takeposterminal"]) ? '' : $_SESSION["takeposterminal"]); ?>");
	$.ajax({
		type: "GET",
		data: { token: '<?php echo currentToken(); ?>' },
		url: "<?php print DOL_URL_ROOT.'/takepos/ajax/ajax.php?action=opendrawer&token='.currentToken().'&term='.urlencode(empty($_SESSION["takeposterminal"]) ? '' : $_SESSION["takeposterminal"]); ?>",
	});
}

function MoreActions(totalactions) {
	for (i = 0; i <= totalactions; i++) {
		$("#action" + i).toggle();
	}
	$("#actionnext").toggle();
	$("#actionprevious").toggle();
}

function ControlCashOpening()
{
	$.colorbox({href:"../compta/cashcontrol/cashcontrol_card.php?action=create&contextpage=takepos", width:"90%", height:"60%", transition:"none", iframe:"true", title:"<?php echo $langs->trans("NewCashFence"); ?>"});
}

function CloseCashFence(rowid)
{
	$.colorbox({href:"../compta/cashcontrol/cashcontrol_card.php?id="+rowid+"&contextpage=takepos", width:"90%", height:"90%", transition:"none", iframe:"true", title:"<?php echo $langs->trans("NewCashFence"); ?>"});
}

function CashReport(rowid)
{
	$.colorbox({href:"../compta/cashcontrol/report.php?id="+rowid+"&contextpage=takepos", width:"60%", height:"90%", transition:"none", iframe:"true", title:"<?php echo $langs->trans("CashReport"); ?>"});
}

/*
 * TakePOS Popup
 * Open the <div id='ModalID'>in a popup. Example with ModalID='ModalCreditNote'
 */
function ModalBox(ModalID)
{
	var modal = document.getElementById(ModalID);
	modal.style.display = "block";
}

function DirectPayment(){
	console.log("DirectPayment");
	$("#poslines").load("invoice.php?place="+place+"&action=valid&token=<?php echo currentToken(); ?>&pay=LIQ", function() {
		$('#invoiceid').val("");
	});
}

function FullScreen() {
	document.documentElement.requestFullscreen();
}

function WeighingScale(callback) {
	console.log("Weighing Scale: invoiceid = " + placeid + ", lineid = " + selectedline);
	<?php if (getDolGlobalString('TAKEPOS_CONNECTOR_TO_WHB_SCALE')) {?>
		<?php if (getDolGlobalString('WEIGHINGSCALE_PROTOCOL') == "diag06") { ?>
			// Protocole Dialog-06, il a besoin du prix unitaire, le demander s'il manque
			var urlProduct;
			if (idproduct == "" && selectedline > 0) {
				urlProduct = "<?php echo DOL_URL_ROOT; ?>/api/index.php/takeposconnector/invoices/" + placeid + "/lines/" + selectedline + "/product";
			} else {
				urlProduct = "<?php echo DOL_URL_ROOT; ?>/api/index.php/products/" + idproduct;
			}
			$.ajax({
				type: "GET",
				headers: { "DOLAPIKEY": '<?php echo $user->api_key; ?>' },
				url: urlProduct,
			})
			.done(function(product) {
				if (callback === undefined) {
					callback = function(qty) {
						$("#poslines").load("invoice.php?token=<?php echo currentToken(); ?>&action=updateqty&place="+place+"&idline="+selectedline+"&number="+qty);
					};
				}
				if (product.fk_unit == "2") {
					askForWeight(product.multiprices_ttc[1], callback, function (errorMessage) {
						console.log("Erreur: " + errorMessage);
					});
				}
			});
		<?php } else { ?>
			// Protocole par défaut de takeposconnector: réception continue du poids/stabilité
			editnumber = globalWeight;
			$("#poslines").load("invoice.php?token=<?php echo currentToken(); ?>&action=updateqty&place="+place+"&idline="+selectedline+"&number="+editnumber, function() {
				editnumber="";
			});
		<?php } ?>
	<?php } else { ?> // utilisation du new TakePOS-Connector PHP: envoie "$" à la balance pour avoir le poids
	$.ajax({
		type: "POST",
		data: { token: 'notrequired' },
		url: '<?php print getDolGlobalString('TAKEPOS_PRINT_SERVER'); ?>/scale/index.php',
	})
	.done(function( editnumber ) {
		$("#poslines").load("invoice.php?token=<?php echo currentToken(); ?>&action=updateqty&place="+place+"&idline="+selectedline+"&number="+editnumber, function() {
				editnumber="";
			});
	});
	<?php } ?>
}

$( document ).ready(function() {
	PrintCategories(0);
	LoadProducts(0);
	Refresh();
	<?php
	// IF NO TERMINAL SELECTED
	if (empty($_SESSION["takeposterminal"]) || $_SESSION["takeposterminal"] == "") {
		print "ModalBox('ModalTerminal');";
	}

	if (getDolGlobalString('TAKEPOS_CONTROL_CASH_OPENING') && !empty($_SESSION["takeposterminal"])) {
		// Look for any cash control fence created today on this terminal, regardless of its status,
		// so the auto-open popup only fires on the first cash control of a calendar day. Without this,
		// refreshing the browser the same day after closing a fence used to immediately re-fire the
		// popup because the closed fences were filtered out by the status check (#38597).
		$sql = "SELECT rowid, status FROM ".MAIN_DB_PREFIX."pos_cash_fence WHERE";
		$sql .= " entity = ".((int) $conf->entity)." AND ";
		$sql .= " posnumber = ".((int) $_SESSION["takeposterminal"])." AND ";
		$sql .= " date_creation > '".$db->idate(dol_get_first_hour(dol_now()))."'";
		$resql = $db->query($sql);
		if ($resql) {
			$obj = $db->fetch_object($resql);
			// If there is no cash control from today open it
			if (!isset($obj->rowid) || is_null($obj->rowid)) {
				print "ControlCashOpening();";
			}
		}
	}
	?>

	/* For Header Scroll */
	var elem1 = $("#topnav-left")[0];
	var elem2 = $("#topnav-right")[0];
	var checkOverflow = function() {
		if (scrollBars().horizontal) $("#topnav").addClass("overflow");
		else  $("#topnav").removeClass("overflow");
	}

	var scrollBars = function(){
		var container= $('#topnav')[0];
		return {
			vertical:container.scrollHeight > container.clientHeight,
			horizontal:container.scrollWidth > container.clientWidth
		}
	}

	$(window).resize(function(){
		checkOverflow();
	});

	   let resizeObserver = new ResizeObserver(() => {
		   checkOverflow();
	   });
		  resizeObserver.observe(elem1);
	   resizeObserver.observe(elem2);
	checkOverflow();

	var pressTimer = [];
	var direction = 1;
	var step = 200;

	$(".indicator").mousedown(function(){
		direction = $(this).hasClass("left") ? -1 : 1;
		scrollTo();
		pressTimer.push(setInterval(scrollTo, 100));
	});

	$(".indicator").mouseup(function(){
		pressTimer.forEach(clearInterval);
	});

	$("body").mouseup(function(){
		pressTimer.forEach(clearInterval);
		console.log("body mouseup");
	});

	function scrollTo(){
		console.log("here");
		var pos = $("#topnav").scrollLeft();
		document.getElementById("topnav").scrollTo({ left: $("#topnav").scrollLeft() + direction * step, behavior: 'smooth' })
	}

	$("#topnav").scroll(function(){
		if (($("#topnav").offsetWidth + $("#topnav").scrollLeft >= $("#topnav").scrollWidth)) {
			console.log("end");
		}
	});
	/* End Header Scroll */
});
</script>

<div class="container">

<?php
if (!getDolGlobalString('TAKEPOS_HIDE_HEAD_BAR')) {
	?>
	<div class="header">
		<div id="topnav" class="topnav">
			<div id="topnav-left" class="topnav-left">
				<div class="inline-block valignmiddle">
				<a class="topnav-terminalhour" onclick="ModalBox('ModalTerminal')">
				<span class="fa fa-cash-register"></span>
				<span class="hideonsmartphone">
				<?php
				if (!empty($_SESSION["takeposterminal"])) {
					echo getDolGlobalString("TAKEPOS_TERMINAL_NAME_".$_SESSION["takeposterminal"], $langs->trans("TerminalName", $_SESSION["takeposterminal"]));
				}
				?>
				</span>
				<?php
				echo '<span class="hideonsmartphone"> - '.dol_print_date(dol_now(), "day").'</span>'; ?>
				</a>
				<?php
				if (isModEnabled('multicurrency')) {
					print '<a class="valignmiddle tdoverflowmax100" id="multicurrency" onclick="ModalBox(\'ModalCurrency\')" title=""><span class="fas fa-coins paddingrightonly"></span>';
					print '<span class="hideonsmartphone">'.$langs->trans("Currency").'</span>';
					print '</a>';
				} ?>
				</div>
				<!-- section for customer -->
				<div class="inline-block valignmiddle" id="customerandsales"></div>
				<input type="hidden" id="idcustomer" value="">
				<!-- section for shopping carts -->
				<div class="inline-block valignmiddle" id="shoppingcart"></div>
				<!-- More info about customer -->
				<div class="inline-block valignmiddle tdoverflowmax150onsmartphone" id="moreinfo"></div>
				<?php
				if (isModEnabled('stock')) {
					?>
				<!-- More info about warehouse -->
				<div class="inline-block valignmiddle tdoverflowmax150onsmartphone" id="infowarehouse"></div>
					<?php
				} ?>
			</div>
			<div id="topnav-right" class="topnav-right">
				<?php
				$reshook = $hookmanager->executeHooks('takepos_login_block_other');
				if ($reshook == 0) {  //Search method
					?>
					<div class="login_block_other takepos">
					<input type="text" id="search" name="search" class="input-nobottom" onkeyup="Search2('<?php echo dol_escape_js($keyCodeForEnter); ?>', null);" placeholder="🔍 Escanea código de barras, escribe 5*código o pulsa F12..." autofocus>
					<a onclick="ClearSearch(false);" class="nohover"><span class="fa fa-backspace"></span></a>
					<a href="<?php echo DOL_URL_ROOT.'/'; ?>" target="backoffice" rel="opener"><!-- we need rel="opener" here, we are on same domain and we need to be able to reuse this tab several times -->
					<span class="fas fa-home"></span></a>
					<?php if (empty($conf->dol_use_jmobile)) { ?>
					<a class="hideonsmartphone" onclick="FullScreen();" title="<?php echo dol_escape_htmltag($langs->trans("ClickFullScreenEscapeToLeave")); ?>"><span class="fa fa-expand-arrows-alt"></span></a>
					<?php } ?>
					</div>
					<?php
				}
				?>
				<div class="login_block_user">
				<?php
				print top_menu_user(1, DOL_URL_ROOT.'/user/logout.php?token='.newToken().'&urlfrom='.urlencode('/takepos/?setterminal='.((int) $term)));
				?>
				</div>
			</div>
			<div class="arrows">
				<span class="indicator left"><i class="fa fa-arrow-left"></i></span>
				<span class="indicator right"><i class="fa fa-arrow-right"></i></span>
			</div>
		</div>
	</div>
	<?php
}
?>

<!-- Modal terminal box -->
<div id="ModalTerminal" class="modal">
	<div class="modal-content">
		<div class="modal-header">
		<?php
		if (!getDolGlobalString('TAKEPOS_FORCE_TERMINAL_SELECT')) {
			?>
			<span class="close" href="#" onclick="document.getElementById('ModalTerminal').style.display = 'none';">&times;</span>
			<?php
		} ?>
		<h3><?php print $langs->trans("TerminalSelect"); ?></h3>
	</div>
	<div class="modal-body">
		<button type="button" class="block" onclick="location.href='index.php?setterminal=1'"><?php print getDolGlobalString("TAKEPOS_TERMINAL_NAME_1", $langs->trans("TerminalName", 1)); ?></button>
		<?php
		$nbloop = getDolGlobalInt('TAKEPOS_NUM_TERMINALS');
		for ($i = 2; $i <= $nbloop; $i++) {
			print '<button type="button" class="block" onclick="location.href=\'index.php?setterminal='.$i.'\'">'.getDolGlobalString("TAKEPOS_TERMINAL_NAME_".$i, $langs->trans("TerminalName", $i)).'</button>';
		}
		?>
	</div>
</div>
</div>

<!-- Modal multicurrency box -->
<?php if (isModEnabled('multicurrency')) { ?>
<div id="ModalCurrency" class="modal">
	<div class="modal-content">
		<div class="modal-header">
			<span class="close" href="#" onclick="document.getElementById('ModalCurrency').style.display = 'none';">&times;</span>
			<h3><?php print $langs->trans("SetMultiCurrencyCode"); ?></h3>
		</div>
		<div class="modal-body">
			<?php
			$sql = 'SELECT code FROM '.MAIN_DB_PREFIX.'multicurrency';
			$sql .= " WHERE entity IN ('".getEntity('multicurrency')."')";
			$resql = $db->query($sql);
			if ($resql) {
				while ($obj = $db->fetch_object($resql)) {
					print '<button type="button" class="block" onclick="location.href=\'index.php?setcurrency='.urlencode($obj->code).'\'">'.$obj->code.'</button>';
				}
			}
			?>
		</div>
	</div>
</div>
<?php } ?>

<!-- Modal popup to create a Credit Note -->
<div id="ModalCreditNote" class="modal">
	<div class="modal-content">
		<div class="modal-header">
		<span class="close" href="#" onclick="document.getElementById('ModalCreditNote').style.display = 'none';">&times;</span>
		<h3><?php print $langs->trans("invoiceAvoirWithLines"); ?></h3>
	</div>
	<div class="modal-body">
		<button type="button" class="block" onclick="CreditNote(); document.getElementById('ModalCreditNote').style.display = 'none';"><?php print $langs->trans("Yes"); ?></button>
		<button type="button" class="block" onclick="document.getElementById('ModalCreditNote').style.display = 'none';"><?php print $langs->trans("No"); ?></button>
	</div>
</div>
</div>

<!-- Modal Note -->
<div id="ModalNote" class="modal">
	<div class="modal-content">
		<div class="modal-header">
		<span class="close" href="#" onclick="document.getElementById('ModalNote').style.display = 'none';">&times;</span>
		<h3><?php print $langs->trans("Note"); ?></h3>
	</div>
	<div class="modal-body">
		<input type="text" class="block" id="textinput">
		<button type="button" class="block" onclick="SetNote(); document.getElementById('ModalNote').style.display = 'none';">OK</button>
	</div>
</div>
</div>

	<div class="row1<?php if (!getDolGlobalString('TAKEPOS_HIDE_HEAD_BAR')) {
		print 'withhead';
					} ?>">

		<div id="poslines" class="div1">
		</div>

		<!-- Panel Derecho Minimalista de Caja (Negro, Blanco y Gris Neutro) -->
		<div id="maxpos-register-panel">
			<div id="maxpos-lcd-box" class="maxpos-lcd-box">
				<div class="maxpos-lcd-top">
					<span id="maxpos-lcd-caja">Caja 1</span>
					<span id="maxpos-lcd-level" class="maxpos-lcd-lvl l1">LISTA 1 · DETAL</span>
				</div>
				<div class="maxpos-lcd-label">TOTAL A PAGAR</div>
				<div id="maxpos-lcd-total" class="maxpos-lcd-total">$ 0</div>
				<div class="maxpos-lcd-foot">
					<span id="maxpos-lcd-count">0 productos</span>
					<button type="button" id="maxpos-lcd-customer" onclick="MaxPosOpenInvoiceName()" title="Poner o editar nombre a esta factura mientras facturas (F6)" style="background:rgba(255,255,255,0.12);color:#ffffff;border:1px solid rgba(255,255,255,0.22);border-radius:6px;padding:2px 8px;font-size:12px;font-weight:700;cursor:pointer;max-width:170px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">✏️ Nombre (F6)</button>
				</div>
			</div>

			<div id="maxpos-active-item-box" class="maxpos-active-item-box">
				<div class="maxpos-ai-head">
					<span id="maxpos-ai-mode-lbl">PRODUCTO ACTIVO</span>
					<span id="maxpos-ai-qty" class="maxpos-ai-qty">—</span>
				</div>
				<div id="maxpos-ai-name" class="maxpos-ai-name">Escanea un código de barras o pulsa F12</div>
				<div class="maxpos-ai-btns">
					<button type="button" class="maxpos-ai-btn" onclick="MaxPosStepQty(-1)" title="Restar 1 (tecla -)">− 1</button>
					<button type="button" class="maxpos-ai-btn primary" onclick="MaxPosOpenWeight()" title="Cambiar cantidad o peso directo (F5 o *)">Cant / Peso (F5)</button>
					<button type="button" class="maxpos-ai-btn" onclick="MaxPosStepQty(1)" title="Sumar 1 (tecla +)">+ 1</button>
				</div>
			</div>

			<div class="maxpos-keys-grid">
				<button type="button" class="maxpos-kbtn" onclick="MaxPosOpenSearch()"><kbd>F12</kbd><span>Buscar</span></button>
				<button type="button" class="maxpos-kbtn" onclick="MaxPosOpenScale()"><kbd>F8</kbd><span>Báscula</span></button>
				<button type="button" class="maxpos-kbtn" onclick="MaxPosOpenPrice()"><kbd>F7</kbd><span>Precio</span></button>
				<button type="button" id="maxpos-edit-toggle-btn" class="maxpos-kbtn edit-key" onclick="MaxPosToggleEditMode()"><kbd>F4</kbd><span>Editar (↑↓)</span></button>
				<button type="button" class="maxpos-kbtn danger-key" onclick="MaxPosDeleteSelectedLine()"><kbd>Supr</kbd><span>Quitar</span></button>
				<button type="button" class="maxpos-kbtn" onclick="MaxPosOpenInvoiceName()" title="Poner o editar el nombre del cliente / pedido en esta factura (F6)"><kbd>F6</kbd><span>Nombre</span></button>
			</div>

			<div class="maxpos-sub-actions">
				<button type="button" class="maxpos-sub-btn" onclick="MaxPosClearCurrentDraft()">Vaciar caja</button>
				<button type="button" class="maxpos-sub-btn" onclick="MaxPosAddFloatingCaja()">+ Nueva caja</button>
			</div>
			<div class="maxpos-sub-actions" style="margin-top:4px;">
				<button type="button" class="maxpos-sub-btn" onclick="MaxPosReprintLastTicket()" title="Reimprimir el último ticket facturado directo en POS-80C (F10)">Últ. Ticket (F10)</button>
				<button type="button" class="maxpos-sub-btn" onclick="MaxPosOpenCashDrawer()" title="Enviar pulso de apertura al cajón monedero (POS-80C)">Abrir Cajón</button>
			</div>

			<div id="maxpos-credit-wrap" class="maxpos-credit-wrap">
				<label id="maxpos-credit-toggle" class="maxpos-credit-toggle" title="Marcar esta factura como Crédito / Fiado (no entra a ventas hoy hasta que paguen)">
					<input type="checkbox" id="maxpos-credit-chk" onchange="MaxPosToggleCreditSale(this.checked)">
					<span class="maxpos-credit-lbl">Crédito / Fiado</span>
					<span id="maxpos-credit-sub" class="maxpos-credit-sub">No suma hoy</span>
				</label>
				<div id="maxpos-panel-credit-cust" class="maxpos-panel-credit-cust">
					<select id="maxpos-panel-cred-sel" onchange="MaxPosOnPanelCreditSelect()">
						<option value="0">— Elegir cliente fiado —</option>
					</select>
					<input type="text" id="maxpos-panel-cred-new" placeholder="O escribe nombre cliente nuevo..." autocomplete="off">
				</div>
			</div>

			<button type="button" id="maxpos-big-pay-btn" class="maxpos-big-pay-btn" onclick="MaxPosHandlePayOrPrint()">
				<span id="maxpos-big-pay-main" class="maxpos-big-pay-main">COBRAR Y FACTURAR</span>
				<span id="maxpos-big-pay-sub" class="maxpos-big-pay-sub">Intro (Enter) o Av Pág</span>
			</button>
		</div>

		<div class="div2">
			<button type="button" class="calcbutton" onclick="Edit(7);">7</button>
			<button type="button" class="calcbutton" onclick="Edit(8);">8</button>
			<button type="button" class="calcbutton" onclick="Edit(9);">9</button>
			<button type="button" id="qty" class="calcbutton2" onclick="Edit('qty')"><?php echo $langs->trans("Qty"); ?></button>
			<button type="button" class="calcbutton" onclick="Edit(4);">4</button>
			<button type="button" class="calcbutton" onclick="Edit(5);">5</button>
			<button type="button" class="calcbutton" onclick="Edit(6);">6</button>
			<button type="button" id="price" class="calcbutton2" onclick="Edit('p')"><?php echo $langs->trans("Price"); ?></button>
			<button type="button" class="calcbutton" onclick="Edit(1);">1</button>
			<button type="button" class="calcbutton" onclick="Edit(2);">2</button>
			<button type="button" class="calcbutton" onclick="Edit(3);">3</button>
			<button type="button" id="reduction" class="calcbutton2" onclick="Edit('r')"><?php echo $langs->trans("LineDiscountShort"); ?></button>
			<button type="button" class="calcbutton" onclick="Edit(0);">0</button>
			<button type="button" class="calcbutton" onclick="Edit('.')">.</button>
			<button type="button" class="calcbutton poscolorblue" onclick="Edit('c')">C</button>
			<?php if ($user->hasRight('takepos', 'editlines')) { ?>
			<button type="button" class="calcbutton2 poscolordelete" id="delete" onclick="deleteline()"><span class="fa fa-trash"></span></button>
			<?php } ?>
		</div>

<?php

// Dependency modulecheck
if (!isModEnabled('invoice')) {
	setEventMessages($langs->trans("ErrorModuleSetupNotComplete", $langs->transnoentitiesnoconv("Invoice")), null, 'errors');
}

// TakePOS setup check
if (isset($_SESSION["takeposterminal"]) && $_SESSION["takeposterminal"]) {
	$sql = "SELECT code, libelle FROM " . MAIN_DB_PREFIX . "c_paiement";
	$sql .= " WHERE entity IN (" . getEntity('c_paiement') . ")";
	$sql .= " AND active = 1";
	$sql .= " ORDER BY libelle";

	$resql = $db->query($sql);
	$paiementsModes = array();
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$paycode = $obj->code;
			if ($paycode == 'LIQ') {
				$paycode = 'CASH';
			}
			if ($paycode == 'CHQ') {
				$paycode = 'CHEQUE';
			}

			$constantforkey = "CASHDESK_ID_BANKACCOUNT_" . $paycode . $_SESSION["takeposterminal"];
			//var_dump($constantforkey.' '.getDolGlobalInt($constantforkey));
			if (getDolGlobalInt($constantforkey) > 0) {
				array_push($paiementsModes, $obj);
			}
		}
	}

	if (empty($paiementsModes) && isModEnabled("bank")) {
		$langs->load('errors');
		setEventMessages($langs->trans("ErrorModuleSetupNotComplete", $langs->transnoentitiesnoconv("TakePOS")), null, 'errors');
		setEventMessages($langs->trans("ProblemIsInSetupOfTerminal", $_SESSION["takeposterminal"]), null, 'errors');
	}
}

if (count($maincategories) == 0) {
	if (getDolGlobalInt('TAKEPOS_ROOT_CATEGORY_ID') > 0) {
		$tmpcategory = new Categorie($db);
		$tmpcategory->fetch(getDolGlobalInt('TAKEPOS_ROOT_CATEGORY_ID'));
		setEventMessages($langs->trans("TakeposNeedsAtLeastOnSubCategoryIntoParentCategory", $tmpcategory->label), null, 'errors');
	} else {
		setEventMessages($langs->trans("TakeposNeedsCategories"), null, 'errors');
	}
}
// User menu and external TakePOS modules
$menus = array();
$r = 0;

if (! getDolGlobalString('TAKEPOS_HIDE_HISTORY')) {
	$menus[$r++] = array('title' => '<span class="fa fa-history paddingrightonly"></span><div class="trunc">'.$langs->trans("History").'</div>', 'action' => 'History();');
}

if (getDolGlobalString('TAKEPOS_HIDE_HEAD_BAR')) {
	if (getDolGlobalString('TAKEPOS_CHOOSE_CONTACT')) {
		$menus[$r++] = array('title' => '<span class="far fa-building paddingrightonly"></span><div class="trunc">'.$langs->trans("Contact").'</div>', 'action' => 'Contact();');
	} else {
		$menus[$r++] = array('title' => '<span class="far fa-building paddingrightonly"></span><div class="trunc">'.$langs->trans("Customer").'</div>', 'action' => 'Customer();');
	}
}

if (!getDolGlobalString('TAKEPOS_BAR_RESTAURANT')) {
	$menus[$r++] = array('title' => '<span class="fa fa-layer-group paddingrightonly"></span><div class="trunc">'.$langs->trans("New").'</div>', 'action' => 'New();');
} else {
	// BAR RESTAURANT specific menu
	$menus[$r++] = array('title' => '<span class="fa fa-layer-group paddingrightonly"></span><div class="trunc">'.$langs->trans("Place").'</div>', 'action' => 'Floors();');
}

// Add a non predefined product
if (!getDolGlobalString('TAKEPOS_NO_FREE_ZONE_PRODUCT')) {
	$menus[$r++] = array('title' => '<span class="fa fa-cube paddingrightonly"></span><div class="trunc">'.$langs->trans("FreeZone").'</div>', 'action' => 'FreeZone();');
}

// BAR RESTAURANT specific menu "Print on kitchen/order printer"
if (getDolGlobalString('TAKEPOS_BAR_RESTAURANT')) {
	if (getDolGlobalString('TAKEPOS_SUPPLEMENTS')) {
		$menus[$r++] = array('title' => '<span class="fa fa-cube  paddingrightonly"></span><div class="trunc">'.$langs->trans("ProductSupplements").'</div>', 'action' => 'LoadProducts(\'supplements\');');
	}

	if (getDolGlobalString('TAKEPOS_ORDER_PRINTERS')) {
		$menus[$r++] = array('title' => '<span class="fa fa-blender-phone paddingrightonly"></span><div class="trunc">'.$langs->trans("SentOrderToKitchen").'</span>', 'action' => 'TakeposPrintingOrder();');
	}
}

// Add a discount
$menus[$r++] = array('title' => '<span class="fa fa-percent paddingrightonly"></span><div class="trunc">'.$langs->trans("InvoiceDiscountShort").'</div>', 'action' => 'Reduction();');

if (!getDolGlobalString('TAKEPOS_NO_SPLIT_SALE')) {
	$menus[$r++] = array('title' => '<span class="fas fa-cut paddingrightonly"></span><div class="trunc">'.$langs->trans("SplitSale").'</div>', 'action' => 'Split();');
}

// Last action that close the sell (payments)
$menus[$r++] = array('title' => '<span class="far fa-money-bill-alt paddingrightonly"></span><div class="trunc">'.$langs->trans("Payment").'</div>', 'action' => 'CloseBill();');
if (getDolGlobalString('TAKEPOS_DIRECT_PAYMENT')) {
	$menus[$r++] = array('title' => '<span class="far fa-money-bill-alt paddingrightonly"></span><div class="trunc">'.$langs->trans("DirectPayment").' <span class="opacitymedium">('.$langs->trans("Cash").')</span></div>', 'action' => 'DirectPayment();');
}

$customprinterallowed = false;
$customprinttemplateallowed = true;

// BAR RESTAURANT specific menu
if (getDolGlobalString('TAKEPOS_BAR_RESTAURANT')) {
	// Button to print receipt before payment
	$customprinterallowed = true;
	$customprinttemplateallowed = true;
}

include_once DOL_DOCUMENT_ROOT.'/blockedlog/lib/blockedlog.lib.php';
if (isALNERunningVersion()) {
	// Custom printer may be allowed if mandatory information in template are guaranteed. For the moment, we prefer not allow this.
	$customprinttemplateallowed = false;
}

// Button to print receipt
// This section should be same than into invoice.php
if (getDolGlobalString('TAKEPOS_PRINT_METHOD') == "takeposconnector") {		// deprecated method
	if (getDolGlobalString('TAKEPOS_PRINT_SERVER') && filter_var(getDolGlobalString('TAKEPOS_PRINT_SERVER'), FILTER_VALIDATE_URL) == true) {
		// If TAKEPOS_PRINT_SERVER is an URL
		$menus[$r++] = array('title' => '<span class="fa fa-receipt paddingrightonly"></span><div class="trunc">'.$langs->trans("PrintTicket").'</div>', 'action' => 'PrintByESCPOSOld(placeid);');
	} else {
		// If TAKEPOS_PRINT_SERVER is an IP
		// Print by calling the receipt.php to get HTML content and send the HTML content to TAKEPOS_PRINT_SERVER:8111/print
		$menus[$r++] = array('title' => '<span class="fa fa-receipt paddingrightonly"></span><div class="trunc">'.$langs->trans("PrintTicket").'</div>', 'action' => 'PrintHTMLToSlashPrint(placeid);');
	}
} elseif ($customprinterallowed && $customprinttemplateallowed && (isModEnabled('receiptprinter') && getDolGlobalInt('TAKEPOS_PRINTER_TO_USE'.$term) > 0) || getDolGlobalString('TAKEPOS_PRINT_METHOD') == "receiptprinter") {		// @phpstan-ignore-line
	// Button Print Receipt on special custom printer using custom template
	$nameOfPrinter = dol_getIdFromCode($db, getDolGlobalInt('TAKEPOS_PRINTER_TO_USE'.$term), 'printer_receipt', 'rowid', 'name', 1);
	$menus[$r++] = array('title' => '<div title="'.dolPrintHTMLForAttribute($langs->trans("PrintOn", $nameOfPrinter)).'"><span class="fa fa-receipt paddingrightonly"></span><div class="trunc">'.$langs->trans("PrintTicket").'</div></div>', 'action' => 'PrintByESCPOS(placeid);');
} else {
	// Button Print Receipt on browser
	$menus[$r++] = array('title' => '<span class="fa fa-receipt paddingrightonly"></span><div class="trunc">'.$langs->trans("PrintTicket").'</div>', 'action' => 'PrintByBrowser(placeid);');
}

if (getDolGlobalString('TAKEPOS_PRINT_METHOD') == "takeposconnector" && getDolGlobalString('TAKEPOS_ORDER_NOTES') == 1) {
	$menus[$r++] = array('title' => '<span class="fa fa-sticky-note paddingrightonly"></span><div class="trunc">'.$langs->trans("OrderNotes").'</div>', 'action' => 'TakeposOrderNotes();');
}


if (getDolGlobalString('TAKEPOS_PRINT_METHOD') == "takeposconnector") {
	$menus[$r++] = array('title' => '<span class="fa fa-receipt paddingrightonly"></span><div class="trunc">'.$langs->trans("DOL_OPEN_DRAWER").'</div>', 'action' => 'OpenDrawer();');
}
if (getDolGlobalInt('TAKEPOS_ADD_BUTTON_OPEN_DRAWER'.$term) > 0) {
	$menus[$r++] = array(
		'title' => '<span class="fa fa-receipt paddingrightonly"></span><div class="trunc">'.$langs->trans("DOL_OPEN_DRAWER").'</div>',
		'action' => 'DolibarrOpenDrawer();',
	);
}

// If there is an open cash control started
$sql = "SELECT rowid, status, entity FROM ".MAIN_DB_PREFIX."pos_cash_fence WHERE";
$sql .= " entity = ".((int) $conf->entity)." AND ";
$sql .= " posnumber = ".((int) empty($_SESSION["takeposterminal"]) ? 0 : $_SESSION["takeposterminal"])." AND ";
$sql .= " date_creation > '".$db->idate(dol_get_first_hour(dol_now()))."'";
$sql .= " AND status = 0";

$resql = $db->query($sql);
if ($resql) {
	$num = $db->num_rows($resql);
	if ($num) {
		$obj = $db->fetch_object($resql);
		$menus[$r++] = array('title' => '<span class="fas fa-file-invoice-dollar paddingrightonly"></span><div class="trunc">'.$langs->trans("CashReport").'</div>', 'action' => 'CashReport('.$obj->rowid.');');
		if ($obj->status == 0) {
			$menus[$r++] = array('title' => '<span class="fas fa-cash-register paddingrightonly"></span><div class="trunc">'.$langs->trans("CloseCashFence").'</div>', 'action' => 'CloseCashFence('.$obj->rowid.');');
		}
	}
}

if (getDolGlobalString('TAKEPOS_HIDE_HEAD_BAR')) {
	$menus[$r++] = array('title' => '<span class="fa fa-sign-out-alt pictofixedwidth"></span><div class="trunc">'.$langs->trans("Logout").'</div>', 'action' => 'window.location.href=\''.DOL_URL_ROOT.'/user/logout.php?token='.newToken().'\';');
}

if (getDolGlobalString('TAKEPOS_WEIGHING_SCALE')) {
	$menus[$r++] = array('title' => '<span class="fa fa-balance-scale pictofixedwidth"></span><div class="trunc">'.$langs->trans("WeighingScale").'</div>', 'action' => 'WeighingScale();');
}

$parameters = array('menus' => $menus);
$reshook = $hookmanager->executeHooks('ActionButtons', $parameters);
if ($reshook == 0) {  //add buttons
	if (is_array($hookmanager->resArray)) {
		foreach ($hookmanager->resArray as $resArray) {
			foreach ($resArray as $butmenu) {
				$menus[$r++] = $butmenu;
			}
		}
	}
} elseif ($reshook == 1) {
	$r = 0; //replace buttons
	if (is_array($hookmanager->resArray)) {
		foreach ($hookmanager->resArray as $resArray) {
			foreach ($resArray as $butmenu) {
				$menus[$r++] = $butmenu;
			}
		}
	}
}

?>
		<!-- Show buttons -->
		<div id="dialogforpopuptakepos"></div>
		<style>
		/* Style de la popup */
		#dialogforpopuptakepos {
			display: none;
			position: fixed;
			top: 20px;
			right: 20px;
			background: #333;
			color: #fff;
			padding: 15px 20px;
			border-radius: 8px;
			box-shadow: 0 0 10px rgba(0,0,0,0.3);
			z-index: 1000;
			font-family: sans-serif;
		}
		</style>

		<div class="div3">
		<?php
		$i = 0;
		foreach ($menus as $menu) {
			$i++;
			if (count($menus) > 12 and $i == 12) {
				echo '<button style="'.(empty($menu['style']) ? '' : $menu['style']).'" type="button" id="actionnext" class="actionbutton" onclick="MoreActions('.count($menus).')">'.$langs->trans("Next").'</button>';
				echo '<button style="display: none;" type="button" id="actionprevious" class="actionbutton" onclick="MoreActions('.count($menus).')">'.$langs->trans("Previous").'</button>';
				echo '<button style="display: none;" type="button" id="action'.$i.'" class="actionbutton" onclick="'.(empty($menu['action']) ? '' : $menu['action']).'">'.$menu['title'].'</button>';
			} elseif ($i > 12) {
				echo '<button style="display: none;" type="button" id="action'.$i.'" class="actionbutton" onclick="'.(empty($menu['action']) ? '' : $menu['action']).'">'.$menu['title'].'</button>';
				// TODO keep style but hide button
			} else {
				echo '<button style="'.(empty($menu['style']) ? '' : $menu['style']).'" type="button" id="action'.$i.'" class="actionbutton" onclick="'.(empty($menu['action']) ? '' : $menu['action']).'">'.$menu['title'].'</button>';
			}
		}

		if (getDolGlobalString('TAKEPOS_HIDE_HEAD_BAR') && !getDolGlobalString('TAKEPOS_HIDE_SEARCH')) {
			print '<!-- Show the search input text -->'."\n";
			print '<div class="margintoponly">';
			print '<input type="text" id="search" class="input-search-takepos input-nobottom" name="search" onkeyup="Search2(\''.dol_escape_js($keyCodeForEnter).'\', null);" style="width: 80%; width:calc(100% - 51px); font-size: 150%;" placeholder="'.dol_escape_htmltag($langs->trans("Search")).'" autofocus> ';
			print '<a class="marginleftonly hideonsmartphone" onclick="ClearSearch(false);">'.img_picto('', 'searchclear.png').'</a>';
			print '</div>';
		}
		?>
		</div>
	</div>

	<div class="row2<?php if (!getDolGlobalString('TAKEPOS_HIDE_HEAD_BAR')) {
		print 'withhead';
					} ?>">

		<!--  Show categories -->
		<?php
		if (getDolGlobalInt('TAKEPOS_HIDE_CATEGORIES') == 1) {
			print '<div class="div4" style= "display: none;">';
		} else {
			print '<div class="div4">';
		}

		$count = 0;
		while ($count < $MAXCATEG) {
			?>
			<div class="wrapper" <?php if ($count == ($MAXCATEG - 2)) {
				echo 'onclick="MoreCategories(\'less\')"';
								 } elseif ($count == ($MAXCATEG - 1)) {
									 echo 'onclick="MoreCategories(\'more\')"';
								 } else {
									 echo 'onclick="LoadProducts('.$count.')"';
								 } ?> id="catdiv<?php echo $count; ?>">
				<?php
				if ($count == ($MAXCATEG - 2)) {
					//echo '<img class="imgwrapper" src="img/arrow-prev-top.png" height="100%" id="catimg'.$count.'" />';
					echo '<span class="fa fa-chevron-left centerinmiddle" style="font-size: 5em; cursor: pointer;"></span>';
				} elseif ($count == ($MAXCATEG - 1)) {
					//echo '<img class="imgwrapper" src="img/arrow-next-top.png" height="100%" id="catimg'.$count.'" />';
					echo '<span class="fa fa-chevron-right centerinmiddle" style="font-size: 5em; cursor: pointer;"></span>';
				} else {
					if (!getDolGlobalString('TAKEPOS_HIDE_CATEGORY_IMAGES')) {
						echo '<img class="imgwrapper" id="catimg'.$count.'" />';
					}
				} ?>
						<?php if ($count != $MAXCATEG - 2 && $count != $MAXCATEG - 1) { ?>
				<div class="description" id="catdivdesc<?php echo $count; ?>">
					<div class="description_content" id="catdesc<?php echo $count; ?>"></div>
				</div>
						<?php } ?>
				<div class="catwatermark" id='catwatermark<?php echo $count; ?>'>...</div>
			</div>
					<?php
					$count++;
		}
		?>
		</div>

		<!--  Show product -->
		<div class="div5<?php if (getDolGlobalInt('TAKEPOS_HIDE_CATEGORIES') == 1) {
			print ' centpercent';
						} ?>">
	<?php
	$count = 0;

	while ($count < $MAXPRODUCT) {
		print '<div class="wrapper2'.(($count >= ($MAXPRODUCT - 2)) ? ' arrow' : '').'" id="prodiv'.$count.'" '; ?>
															<?php if ($count == ($MAXPRODUCT - 2)) {
																?> onclick="MoreProducts('less')" <?php
															}
															if ($count == ($MAXPRODUCT - 1)) {
																?> onclick="MoreProducts('more')" <?php
															} else {
																echo 'onclick="ClickProduct('.((int) $count).')"';
															} ?>>
					<?php
					if ($count == ($MAXPRODUCT - 2)) {
						//echo '<img class="imgwrapper" src="img/arrow-prev-top.png" height="100%" id="proimg'.$count.'" />';
						print '<span class="fa fa-chevron-left centerinmiddle" style="font-size: 5em; cursor: pointer;"></span>';
					} elseif ($count == ($MAXPRODUCT - 1)) {
						//echo '<img class="imgwrapper" src="img/arrow-next-top.png" height="100%" id="proimg'.$count.'" />';
						print '<span class="fa fa-chevron-right centerinmiddle" style="font-size: 5em; cursor: pointer;"></span>';
					} else {
						if (!getDolGlobalString('TAKEPOS_HIDE_PRODUCT_PRICES')) {
							print '<div class="" id="proprice'.$count.'"></div>';
						}
						if (getDolGlobalString('TAKEPOS_HIDE_PRODUCT_IMAGES')) {
							print '<button type="button" id="probutton'.$count.'" class="productbutton" style="display: none;"></button>';
						} else {
							print '<img class="imgwrapper" title="" id="proimg'.$count.'">';
						}
					} ?>
						<?php if ($count != $MAXPRODUCT - 2 && $count != $MAXPRODUCT - 1 && !getDolGlobalString('TAKEPOS_HIDE_PRODUCT_IMAGES')) { ?>
					<div class="description" id="prodivdesc<?php echo $count; ?>">
						<div class="description_content" id="prodesc<?php echo $count; ?>"></div>
					</div>
						<?php } ?>
					<div class="catwatermark" id='prowatermark<?php echo $count; ?>'>...</div>
				</div>
						<?php
						$count++;
	}
	?>
				<input type="hidden" id="search_start_less" value="0">
				<input type="hidden" id="search_start_more" value="0">
				<input type="hidden" id="search_pagination" value="">
		</div>
	</div>
</div>

<!-- Max Ahorro Mayorista: Atajos rápidos TPV (F12 Buscar, F5 Peso manual, F8 Báscula, F7 Precio, Editar, Av Pág / Intro Cobrar e Imprimir) -->
<style>
#maxpos-shortcut-bar {
	position: fixed;
	bottom: 8px;
	left: 10px;
	right: 10px;
	z-index: 950;
	display: flex;
	gap: 6px;
	flex-wrap: wrap;
	align-items: center;
	font-family: Arial, sans-serif;
	pointer-events: none;
}
#maxpos-shortcut-bar > * {
	pointer-events: auto;
}
.maxpos-pill {
	background: #1f3b5c;
	color: #fff;
	border: 1px solid #355c8a;
	border-radius: 6px;
	padding: 6px 10px;
	font-size: 13px;
	font-weight: 600;
	cursor: pointer;
	box-shadow: 0 2px 6px rgba(0,0,0,0.25);
	transition: background 0.15s, transform 0.1s;
}
.maxpos-pill:hover {
	background: #2c5282;
}
.maxpos-pill kbd {
	background: #f6c945;
	color: #111;
	border-radius: 4px;
	padding: 1px 5px;
	margin-right: 5px;
	font-size: 12px;
	font-weight: 700;
}
.maxpos-pill.edit-btn {
	background: #475569;
	border-color: #64748b;
}
.maxpos-pill.edit-btn.active {
	background: #d97706;
	border-color: #f59e0b;
	color: #fff;
	box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.45);
}
.maxpos-pill.pay-btn {
	background: #15803d;
	border-color: #22c55e;
}
.maxpos-pill.pay-btn:hover {
	background: #166534;
}
.maxpos-pill.scale-btn {
	background: #0f766e;
	border-color: #14b8a6;
}
.maxpos-pill.scale-btn:hover {
	background: #115e59;
}
.maxpos-list-switch {
	display: inline-flex;
	background: #f4f4f5;
	border: 1px solid #d4d4d8;
	border-radius: 8px;
	padding: 2px;
	gap: 2px;
}
.maxpos-list-opt {
	border: none;
	border-radius: 6px;
	padding: 5px 11px;
	font-size: 12px;
	font-weight: 700;
	cursor: pointer;
	color: #52525b;
	background: transparent;
	transition: all 0.14s;
	white-space: nowrap;
}
.maxpos-list-opt:hover {
	color: #111111;
	background: #e4e4e7;
}
.maxpos-list-opt.active-detal,
.maxpos-list-opt.active-mayor {
	background: #111111;
	color: #ffffff;
	box-shadow: 0 1px 2px rgba(0,0,0,0.12);
}
.maxpos-list-switch.is-mayor {
	border-color: #111111;
}
.maxpos-col-active,
.maxpos-col-active-detal {
	background: #f4f4f5 !important;
	color: #111111 !important;
	font-weight: 800 !important;
}
.maxpos-mixed-box {
	display: none;
	background: #fafafa;
	border: 1px solid #e4e4e7;
	border-radius: 8px;
	padding: 10px 12px;
	margin-bottom: 10px;
}
.maxpos-mixed-box.open {
	display: block;
}
.maxpos-mixed-grid {
	display: grid;
	grid-template-columns: 1fr 1fr 1fr;
	gap: 8px;
	align-items: end;
}
#maxpos-edit-banner {
	display: none;
	position: fixed;
	top: 100px;
	left: 16px;
	z-index: 980;
	background: #111111;
	border: 1px solid #27272a;
	color: #ffffff;
	border-radius: 9px;
	padding: 9px 13px;
	font-family: 'Segoe UI', Arial, sans-serif;
	font-size: 12.5px;
	font-weight: 600;
	box-shadow: 0 10px 28px rgba(0,0,0,0.22);
	max-width: 680px;
}
#maxpos-edit-banner.open {
	display: block;
}
.maxpos-edit-banner-actions {
	margin-top: 7px;
	display: flex;
	gap: 6px;
	flex-wrap: wrap;
}
.maxpos-mini-btn {
	background: #27272a;
	color: #fff;
	border: 1px solid #3f3f46;
	border-radius: 5px;
	padding: 4px 9px;
	font-size: 11.5px;
	font-weight: 700;
	cursor: pointer;
}
.maxpos-mini-btn:hover { background: #3f3f46; }
.maxpos-mini-btn.danger {
	background: #27272a;
	border-color: #991b1b;
	color: #fca5a5;
}
.maxpos-mini-btn.close-edit {
	background: #ffffff;
	color: #111111;
	border-color: #ffffff;
}
body.maxpos-edit-mode .posinvoiceline {
	cursor: pointer !important;
	outline: 1px dashed #a1a1aa;
}
body.maxpos-edit-mode .posinvoiceline:hover {
	background-color: #f4f4f5 !important;
}
body.maxpos-edit-mode .posinvoiceline.selected {
	background-color: #e4e4e7 !important;
	outline: 2px solid #111111 !important;
}
#maxpos-toast {
	display: none;
	position: fixed;
	bottom: 20px;
	left: 16px;
	z-index: 10100;
	background: #111111;
	color: #ffffff;
	border: 1px solid #27272a;
	border-left: 3px solid #ffffff;
	border-radius: 8px;
	padding: 10px 14px;
	font-family: 'Segoe UI', Arial, sans-serif;
	font-size: 13px;
	font-weight: 600;
	box-shadow: 0 10px 26px rgba(0,0,0,0.28);
	max-width: 460px;
}
.maxpos-overlay {
	display: none;
	position: fixed;
	inset: 0;
	background: rgba(9, 9, 11, 0.56);
	backdrop-filter: blur(2px);
	z-index: 10050;
	align-items: center;
	justify-content: center;
	font-family: 'Segoe UI', Arial, sans-serif;
}
.maxpos-overlay.open {
	display: flex;
}
.maxpos-dialog {
	background: #ffffff;
	color: #111111;
	width: 92%;
	max-width: 680px;
	border-radius: 12px;
	border: 1px solid #e4e4e7;
	box-shadow: 0 20px 50px rgba(0,0,0,0.26);
	overflow: hidden;
	max-height: 94vh;
	display: flex;
	flex-direction: column;
}
.maxpos-dialog.compact {
	max-width: 470px;
}
.maxpos-dialog.checkout {
	max-width: 560px;
}
.maxpos-dialog.receipt {
	max-width: 580px;
}
.maxpos-dialog-header,
.maxpos-dialog-header.green,
.maxpos-dialog-header.teal {
	background: #111111;
	color: #ffffff !important;
	padding: 13px 16px;
	display: flex;
	justify-content: space-between;
	align-items: center;
	font-size: 15px;
	font-weight: 700;
	letter-spacing: 0.1px;
}
.maxpos-dialog-header span,
.maxpos-dialog-header button {
	color: #ffffff !important;
}
.maxpos-dialog-close {
	background: transparent;
	border: none;
	color: #ffffff;
	font-size: 22px;
	line-height: 1;
	cursor: pointer;
	opacity: 0.8;
}
.maxpos-dialog-close:hover { opacity: 1; }
.maxpos-dialog-body {
	padding: 16px;
	overflow-y: auto;
}
.maxpos-input {
	width: 100%;
	box-sizing: border-box;
	font-size: 20px;
	padding: 10px 12px;
	border: 1.5px solid #d4d4d8;
	border-radius: 8px;
	outline: none;
	color: #111111;
	background: #ffffff;
}
.maxpos-input:focus {
	border-color: #111111;
	box-shadow: 0 0 0 3px rgba(17,17,17,0.1);
}
#maxpos-search-results {
	margin-top: 10px;
	max-height: 320px;
	overflow-y: auto;
	border: 1px solid #e4e4e7;
	border-radius: 8px;
}
.maxpos-search-table {
	width: 100%;
	border-collapse: collapse;
	font-size: 13.5px;
}
.maxpos-search-table th {
	background: #fafafa;
	color: #52525b;
	text-align: left;
	padding: 8px 10px;
	position: sticky;
	top: 0;
	border-bottom: 1px solid #e4e4e7;
	font-size: 11.5px;
	text-transform: uppercase;
	letter-spacing: 0.3px;
}
.maxpos-search-table td {
	padding: 8px 10px;
	border-bottom: 1px solid #f4f4f5;
	cursor: pointer;
}
.maxpos-search-table tr.active td,
.maxpos-search-table tr:hover td {
	background: #f4f4f5;
}
.maxpos-prod-badge {
	background: #f4f4f5;
	border: 1px solid #e4e4e7;
	border-radius: 8px;
	padding: 9px 11px;
	margin-bottom: 12px;
	font-size: 13.5px;
	font-weight: 600;
	color: #18181b;
}
.maxpos-prod-badge.editing {
	background: #18181b;
	border-color: #111111;
	color: #ffffff;
}
.maxpos-quick-weights {
	display: flex;
	gap: 6px;
	flex-wrap: wrap;
	margin-top: 10px;
}
.maxpos-quick-btn {
	background: #ffffff;
	border: 1px solid #d4d4d8;
	border-radius: 6px;
	padding: 6px 10px;
	font-size: 12.5px;
	font-weight: 700;
	cursor: pointer;
	color: #18181b;
}
.maxpos-quick-btn:hover {
	background: #111111;
	color: #ffffff;
	border-color: #111111;
}
.maxpos-scale-lcd {
	background: #111111;
	color: #ffffff;
	font-family: 'Segoe UI', Arial, sans-serif;
	font-variant-numeric: tabular-nums;
	font-size: 38px;
	font-weight: 800;
	text-align: right;
	padding: 12px 16px;
	border-radius: 9px;
	border: 1px solid #27272a;
	letter-spacing: 0.5px;
	margin-bottom: 10px;
}
.maxpos-scale-row {
	display: flex;
	gap: 8px;
	align-items: center;
	flex-wrap: wrap;
	margin-bottom: 10px;
}
.maxpos-scale-status {
	font-size: 12px;
	font-weight: 700;
	padding: 4px 8px;
	border-radius: 5px;
	background: #f4f4f5;
	color: #52525b;
}
.maxpos-scale-status.ok {
	background: #111111;
	color: #ffffff;
}
.maxpos-scale-status.err {
	background: #fef2f2;
	color: #991b1b;
}
.maxpos-pay-summary {
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 10px;
	margin-bottom: 12px;
}
.maxpos-pay-box {
	border-radius: 9px;
	padding: 11px 12px;
	text-align: center;
}
.maxpos-pay-box.total {
	background: #111111;
	color: #ffffff;
}
.maxpos-pay-box.change {
	background: #f4f4f5;
	color: #111111;
	border: 1.5px solid #d4d4d8;
}
.maxpos-pay-box.change.due {
	background: #fef2f2;
	color: #991b1b;
	border-color: #fecaca;
}
.maxpos-pay-box-label {
	font-size: 11px;
	text-transform: uppercase;
	opacity: 0.78;
	letter-spacing: 0.6px;
	font-weight: 700;
}
.maxpos-pay-box-val {
	font-size: 27px;
	font-weight: 900;
	margin-top: 2px;
	font-variant-numeric: tabular-nums;
}
.maxpos-pay-methods {
	display: grid;
	grid-template-columns: repeat(5, 1fr);
	gap: 6px;
	margin-bottom: 12px;
}
.maxpos-method-btn {
	border: 1px solid #d4d4d8;
	background: #ffffff;
	color: #27272a;
	border-radius: 8px;
	padding: 9px 5px;
	font-size: 12px;
	font-weight: 700;
	cursor: pointer;
	text-align: center;
	transition: all 0.12s;
}
.maxpos-method-btn:hover { background: #f4f4f5; }
.maxpos-method-btn.active {
	border-color: #111111;
	background: #111111;
	color: #ffffff;
}
.maxpos-receipt-banner {
	background: #f4f4f5;
	border: 1px solid #d4d4d8;
	border-radius: 8px;
	padding: 10px 12px;
	margin-bottom: 10px;
	display: flex;
	justify-content: space-between;
	align-items: center;
	flex-wrap: wrap;
	gap: 8px;
	color: #111111;
	font-size: 13.5px;
	font-weight: 700;
}
.maxpos-receipt-frame-wrap {
	background: #e4e4e7;
	border: 1px solid #d4d4d8;
	border-radius: 8px;
	padding: 12px;
	display: flex;
	justify-content: center;
}
#maxpos-receipt-iframe {
	width: 350px;
	max-width: 100%;
	height: 490px;
	max-height: 62vh;
	border: 1px solid #d4d4d8;
	background: #f4f4f5;
	border-radius: 6px;
	box-shadow: 0 4px 16px rgba(0,0,0,0.12);
}
.maxpos-dialog-actions {
	margin-top: 14px;
	display: flex;
	justify-content: flex-end;
	gap: 8px;
	flex-wrap: wrap;
}
.maxpos-btn-primary {
	background: #111111;
	color: #ffffff;
	border: 1px solid #111111;
	border-radius: 7px;
	padding: 9px 16px;
	font-size: 14px;
	font-weight: 700;
	cursor: pointer;
}
.maxpos-btn-primary:hover {
	background: #27272a;
}
.maxpos-btn-secondary {
	background: #ffffff;
	color: #18181b !important;
	border: 1px solid #d4d4d8;
	border-radius: 7px;
	padding: 9px 14px;
	font-size: 13.5px;
	font-weight: 700;
	cursor: pointer;
	text-decoration: none;
}
.maxpos-btn-secondary:hover {
	background: #f4f4f5;
	border-color: #a1a1aa;
}
.maxpos-btn-cancel {
	background: #f4f4f5;
	color: #27272a;
	border: 1px solid #d4d4d8;
	border-radius: 7px;
	padding: 9px 14px;
	font-size: 13.5px;
	font-weight: 700;
	cursor: pointer;
}
.maxpos-btn-cancel:hover {
	background: #e4e4e7;
}
.maxpos-hint {
	margin-top: 8px;
	font-size: 12px;
	color: #71717a;
}
.maxpos-error {
	margin-top: 8px;
	color: #b91c1c;
	font-size: 13px;
	font-weight: 600;
	display: none;
}
/* ==================== INTERFAZ MINIMALISTA NEGRO Y BLANCO ==================== */
body.bodytakepos {
	background: #f4f4f5 !important;
	font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, Arial, sans-serif !important;
	color: #111111 !important;
}
.row2withhead, .row2, .div2, .div3, #shoppingcart, #moreinfo, #infowarehouse, #maxpos-shortcut-bar {
	display: none !important;
}
.header {
	height: 46px !important;
	background: #111111 !important;
	border-bottom: 1px solid #27272a !important;
}
.topnav {
	background: #111111 !important;
	height: 46px !important;
}
.topnav a, .topnav span {
	color: #e4e4e7 !important;
}
#search {
	background: #ffffff !important;
	color: #111111 !important;
	border: 1.5px solid #d4d4d8 !important;
	border-radius: 7px !important;
	padding: 5px 12px !important;
	font-size: 13.5px !important;
	font-weight: 600 !important;
	min-width: 340px !important;
	box-shadow: none !important;
}
#search:focus {
	border-color: #ffffff !important;
	box-shadow: 0 0 0 2px rgba(255,255,255,0.28) !important;
}
.row1withhead, .row1 {
	position: fixed !important;
	top: 94px !important;
	left: 0 !important;
	right: 0 !important;
	bottom: 0 !important;
	height: auto !important;
	display: flex !important;
	gap: 14px !important;
	padding: 14px !important;
	background: #f4f4f5 !important;
	box-sizing: border-box !important;
}
#poslines.div1 {
	flex: 1 1 auto !important;
	width: auto !important;
	height: 100% !important;
	float: none !important;
	background: #ffffff !important;
	border: 1px solid #e4e4e7 !important;
	border-radius: 12px !important;
	padding: 14px 16px !important;
	overflow-y: auto !important;
	box-shadow: 0 1px 3px rgba(0,0,0,0.04) !important;
	box-sizing: border-box !important;
}
#poslines table {
	width: 100% !important;
	border-collapse: collapse !important;
}
#poslines .posinvoiceline td {
	padding: 11px 8px !important;
	font-size: 14.5px !important;
	border-bottom: 1px solid #f4f4f5 !important;
	color: #18181b !important;
}
#poslines .posinvoiceline.selected td {
	background: #f4f4f5 !important;
	color: #111111 !important;
	font-weight: 700 !important;
}
body.maxpos-edit-mode #poslines .posinvoiceline.selected td {
	background: #18181b !important;
	color: #ffffff !important;
	border-top: 1px solid #111111 !important;
	border-bottom: 1px solid #111111 !important;
}
body.maxpos-edit-mode #poslines .posinvoiceline.selected td:first-child::before {
	content: '▸ ';
	color: #ffffff;
	font-weight: 900;
}
#maxpos-register-panel {
	width: 356px;
	flex-shrink: 0;
	height: 100%;
	display: flex;
	flex-direction: column;
	gap: 10px;
	box-sizing: border-box;
	overflow-y: auto;
}
.maxpos-lcd-box {
	background: #111111;
	color: #ffffff;
	border-radius: 12px;
	padding: 16px 18px;
	box-shadow: 0 4px 14px rgba(0,0,0,0.12);
	border: 1px solid #27272a;
}
.maxpos-lcd-box.is-mayor {
	background: #18181b;
	border: 2px solid #111111;
}
.maxpos-lcd-top {
	display: flex;
	justify-content: space-between;
	align-items: center;
	font-size: 12px;
	font-weight: 700;
	color: #a1a1aa;
	margin-bottom: 8px;
}
.maxpos-lcd-lvl {
	padding: 2px 8px;
	border-radius: 5px;
	font-size: 10.5px;
	font-weight: 800;
	letter-spacing: 0.4px;
}
.maxpos-lcd-lvl.l1 { background: #27272a; color: #f4f4f5; }
.maxpos-lcd-lvl.l2 { background: #ffffff; color: #111111; }
.maxpos-lcd-label {
	font-size: 10.5px;
	text-transform: uppercase;
	letter-spacing: 1px;
	color: #a1a1aa;
	font-weight: 700;
}
.maxpos-lcd-total {
	font-size: 42px;
	font-weight: 900;
	line-height: 1.06;
	margin: 4px 0 8px;
	color: #ffffff;
	font-variant-numeric: tabular-nums;
	text-align: right;
	letter-spacing: -0.5px;
}
.maxpos-lcd-foot {
	display: flex;
	justify-content: space-between;
	font-size: 12px;
	color: #d4d4d8;
	border-top: 1px solid #27272a;
	padding-top: 8px;
}
.maxpos-active-item-box {
	background: #ffffff;
	border: 1px solid #e4e4e7;
	border-radius: 10px;
	padding: 11px 13px;
}
.maxpos-active-item-box.editing {
	border: 1.5px solid #111111;
	background: #fafafa;
}
.maxpos-ai-head {
	display: flex;
	justify-content: space-between;
	align-items: center;
	font-size: 10.5px;
	font-weight: 800;
	letter-spacing: 0.4px;
	color: #71717a;
	margin-bottom: 4px;
}
.maxpos-ai-qty {
	background: #f4f4f5;
	color: #111111;
	border: 1px solid #e4e4e7;
	padding: 1px 8px;
	border-radius: 5px;
	font-size: 11.5px;
	font-weight: 800;
}
.maxpos-ai-name {
	font-size: 13.5px;
	font-weight: 700;
	color: #111111;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
	margin-bottom: 9px;
}
.maxpos-ai-btns {
	display: grid;
	grid-template-columns: 0.75fr 1.6fr 0.75fr;
	gap: 6px;
}
.maxpos-ai-btn {
	border: 1px solid #d4d4d8;
	background: #ffffff;
	color: #111111;
	border-radius: 7px;
	padding: 7px 6px;
	font-size: 12.5px;
	font-weight: 700;
	cursor: pointer;
	transition: all 0.12s;
}
.maxpos-ai-btn:hover { background: #f4f4f5; border-color: #a1a1aa; }
.maxpos-ai-btn.primary {
	background: #111111;
	color: #ffffff;
	border-color: #111111;
}
.maxpos-ai-btn.primary:hover { background: #27272a; }
.maxpos-keys-grid {
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 7px;
}
.maxpos-kbtn {
	display: flex;
	align-items: center;
	gap: 8px;
	background: #ffffff;
	color: #18181b;
	border: 1px solid #e4e4e7;
	border-radius: 8px;
	padding: 10px 11px;
	font-size: 13px;
	font-weight: 700;
	cursor: pointer;
	transition: all 0.12s;
}
.maxpos-kbtn:hover {
	background: #f4f4f5;
	border-color: #a1a1aa;
}
.maxpos-kbtn:active { transform: translateY(1px); }
.maxpos-kbtn kbd {
	background: #f4f4f5;
	color: #52525b;
	border: 1px solid #e4e4e7;
	border-radius: 4px;
	padding: 1px 6px;
	font-size: 11px;
	font-weight: 800;
	font-family: inherit;
}
.maxpos-kbtn.edit-key.active {
	background: #111111;
	color: #ffffff;
	border-color: #111111;
}
.maxpos-kbtn.edit-key.active kbd {
	background: #27272a;
	color: #ffffff;
	border-color: #3f3f46;
}
.maxpos-kbtn.danger-key:hover {
	color: #b91c1c;
	border-color: #fecaca;
	background: #fef2f2;
}
.maxpos-sub-actions {
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 7px;
}
.maxpos-sub-btn {
	background: transparent;
	color: #71717a;
	border: 1px dashed #d4d4d8;
	border-radius: 7px;
	padding: 7px 10px;
	font-size: 12px;
	font-weight: 600;
	cursor: pointer;
}
.maxpos-sub-btn:hover { background: #ffffff; color: #111111; border-color: #a1a1aa; }
.maxpos-credit-wrap {
	display: flex;
	flex-direction: column;
	gap: 6px;
}
.maxpos-credit-toggle {
	display: flex;
	align-items: center;
	gap: 8px;
	background: #ffffff;
	color: #18181b;
	border: 1px solid #d4d4d8;
	border-radius: 8px;
	padding: 8px 11px;
	cursor: pointer;
	user-select: none;
	transition: all 0.12s;
}
.maxpos-credit-toggle:hover { border-color: #111111; }
.maxpos-credit-toggle.active {
	background: #111111;
	color: #ffffff;
	border-color: #111111;
}
.maxpos-credit-toggle input[type="checkbox"] {
	width: 16px;
	height: 16px;
	margin: 0;
	accent-color: #111111;
	cursor: pointer;
}
.maxpos-credit-lbl {
	font-size: 13px;
	font-weight: 800;
}
.maxpos-credit-sub {
	margin-left: auto;
	font-size: 11px;
	color: #71717a;
	font-weight: 600;
}
.maxpos-credit-toggle.active .maxpos-credit-sub { color: #d4d4d8; }
.maxpos-panel-credit-cust {
	display: none;
	flex-direction: column;
	gap: 5px;
	background: #ffffff;
	border: 1px solid #111111;
	border-radius: 8px;
	padding: 8px;
}
.maxpos-panel-credit-cust.open { display: flex; }
.maxpos-panel-credit-cust select,
.maxpos-panel-credit-cust input {
	width: 100%;
	box-sizing: border-box;
	padding: 6px 8px;
	border: 1px solid #d4d4d8;
	border-radius: 6px;
	font-size: 12.5px;
	color: #111111;
	background: #ffffff;
}
.maxpos-credit-box {
	display: none;
	background: #fafafa;
	border: 1.5px solid #111111;
	border-radius: 8px;
	padding: 10px 12px;
	margin-bottom: 10px;
}
.maxpos-credit-box.open { display: block; }
.maxpos-big-pay-btn {
	margin-top: auto;
	background: #111111;
	color: #ffffff;
	border: none;
	border-radius: 10px;
	padding: 16px 14px;
	cursor: pointer;
	box-shadow: 0 6px 18px rgba(0,0,0,0.16);
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 2px;
	transition: background 0.14s, transform 0.08s;
}
.maxpos-big-pay-btn:hover { background: #27272a; }
.maxpos-big-pay-btn:active { transform: translateY(1px); }
.maxpos-big-pay-main { font-size: 17px; font-weight: 800; letter-spacing: 0.4px; }
.maxpos-big-pay-sub { font-size: 11.5px; color: #a1a1aa; font-weight: 600; }

/* Barra superior minimalista blanca: Cajas + Tarifa + Cierre / Facturas / Admin */
#maxpos-floating-cajas {
	position: fixed;
	top: 46px;
	left: 0;
	right: 0;
	height: 48px;
	z-index: 955;
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 10px;
	background: #ffffff;
	border-bottom: 1px solid #e4e4e7;
	padding: 0 14px;
	font-family: 'Segoe UI', Arial, sans-serif;
	overflow-x: auto;
}
#maxpos-edit-banner {
	top: 100px !important;
	left: 16px !important;
	max-width: 680px !important;
}
.maxpos-float-handle {
	color: #71717a;
	font-size: 11px;
	font-weight: 800;
	text-transform: uppercase;
	letter-spacing: 0.6px;
	white-space: nowrap;
}
.maxpos-caja-tab {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	background: #ffffff;
	color: #3f3f46;
	border: 1px solid #e4e4e7;
	border-radius: 7px;
	padding: 5px 10px;
	font-size: 12px;
	font-weight: 700;
	cursor: pointer;
	transition: all 0.12s;
	white-space: nowrap;
}
.maxpos-caja-tab:hover {
	background: #f4f4f5;
	border-color: #a1a1aa;
}
.maxpos-caja-tab.has-items {
	border-color: #18181b;
	color: #111111;
}
.maxpos-caja-tab.active,
.maxpos-caja-tab.active.is-mayor {
	background: #111111;
	border-color: #111111;
	color: #ffffff;
	box-shadow: none;
}
.maxpos-caja-lvl {
	font-size: 10px;
	font-weight: 800;
	padding: 1px 5px;
	border-radius: 4px;
	background: #e4e4e7;
	color: #18181b;
}
.maxpos-caja-tab.active .maxpos-caja-lvl {
	background: #27272a;
	color: #ffffff;
}
.maxpos-caja-lvl.l2 {
	background: #18181b;
	color: #ffffff;
}
.maxpos-caja-tab.active .maxpos-caja-lvl.l2 {
	background: #ffffff;
	color: #111111;
}
.maxpos-caja-tot {
	font-size: 12px;
	font-weight: 800;
	color: #111111;
	font-variant-numeric: tabular-nums;
}
.maxpos-caja-tab.active .maxpos-caja-tot {
	color: #ffffff;
}
.maxpos-caja-empty {
	font-size: 11px;
	color: #a1a1aa;
	font-weight: 500;
}
.maxpos-caja-tab.active .maxpos-caja-empty {
	color: #a1a1aa;
}
.maxpos-caja-close {
	margin-left: 2px;
	color: #a1a1aa;
	font-weight: 800;
	font-size: 12px;
	padding: 0 3px;
	border-radius: 3px;
}
.maxpos-caja-close:hover {
	background: #b91c1c;
	color: #fff;
}
.maxpos-caja-add {
	background: #ffffff;
	color: #3f3f46;
	border: 1px solid #d4d4d8;
	border-radius: 7px;
	padding: 5px 9px;
	font-size: 12px;
	font-weight: 700;
	cursor: pointer;
	white-space: nowrap;
}
.maxpos-caja-add:hover {
	background: #f4f4f5;
	color: #111111;
	border-color: #a1a1aa;
}
.maxpos-nav-link {
	display: inline-flex;
	align-items: center;
	gap: 5px;
	background: #ffffff;
	color: #18181b !important;
	border: 1px solid #d4d4d8;
	border-radius: 7px;
	padding: 5px 11px;
	font-size: 12px;
	font-weight: 700;
	text-decoration: none;
	white-space: nowrap;
	transition: all 0.12s;
}
.maxpos-nav-link:hover {
	background: #f4f4f5;
	border-color: #111111;
}
.maxpos-nav-link.dark {
	background: #111111;
	color: #ffffff !important;
	border-color: #111111;
}
.maxpos-nav-link.dark:hover {
	background: #27272a;
}
/* F5 selector Gramos vs Unidades + vista previa */
.maxpos-wmode-bar {
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 6px;
	margin-bottom: 10px;
}
.maxpos-wmode-btn {
	border: 1px solid #d4d4d8;
	background: #ffffff;
	color: #3f3f46;
	border-radius: 7px;
	padding: 7px 8px;
	font-size: 12.5px;
	font-weight: 700;
	cursor: pointer;
	text-align: center;
}
.maxpos-wmode-btn.active-g,
.maxpos-wmode-btn.active-u {
	border-color: #111111;
	background: #111111;
	color: #ffffff;
}
.maxpos-wpreview,
.maxpos-wpreview.unit-mode {
	background: #f4f4f5;
	border: 1px solid #d4d4d8;
	color: #111111;
	border-radius: 7px;
	padding: 9px 12px;
	font-size: 15px;
	font-weight: 800;
	text-align: center;
	margin-bottom: 10px;
}
</style>

<!-- Barra Superior Minimalista: Cajas + Tarifa + Cierre Nocturno / Facturas / Admin -->
<div id="maxpos-floating-cajas">
	<div style="display:flex;align-items:center;gap:6px;flex-wrap:nowrap;">
		<span id="maxpos-float-drag" class="maxpos-float-handle">Cajas</span>
		<div id="maxpos-floating-list" style="display:flex;gap:5px;flex-wrap:nowrap;align-items:center;"></div>
		<button type="button" class="maxpos-caja-add" onclick="MaxPosAddFloatingCaja()" title="Abrir otra caja simultánea (F9)">+ Nueva</button>
		<button type="button" class="maxpos-caja-add" onclick="MaxPosOpenNewBrowserTab()" title="Abrir en otra pestaña del navegador">↗ Pestaña</button>
	</div>
	<div style="display:flex;align-items:center;gap:7px;flex-shrink:0;">
		<div id="maxpos-list-switch" class="maxpos-list-switch" title="Cambiar tarifa activa del ticket (Atajo F2)">
			<button type="button" id="maxpos-btn-l1" class="maxpos-list-opt active-detal" onclick="MaxPosSwitchPriceList(1)">Detal</button>
			<button type="button" id="maxpos-btn-l2" class="maxpos-list-opt" onclick="MaxPosSwitchPriceList(2)">Mayorista</button>
		</div>
		<?php if ($user->admin || $user->hasRight('produit', 'creer')) { ?>
		<a class="maxpos-nav-link" href="<?php echo DOL_URL_ROOT; ?>/custom/maxpos/index.php?tab=closure" target="_blank" title="Hacer el cierre de caja nocturno e imprimir tirilla Z">Cierre de Caja</a>
		<a class="maxpos-nav-link" href="<?php echo DOL_URL_ROOT; ?>/custom/maxpos/index.php?tab=invoices" target="_blank" title="Ver y reimprimir todas las facturas del día">Facturas Hoy</a>
		<a class="maxpos-nav-link dark" href="<?php echo DOL_URL_ROOT; ?>/custom/maxpos/index.php" target="_blank" title="Abrir Panel de Administración completo">Administración</a>
		<?php } ?>
	</div>
</div>

<div id="maxpos-toast"></div>

<div id="maxpos-edit-banner">
	<div id="maxpos-edit-banner-text">✏️ MODO EDICIÓN (sin mouse): usa ↑ / ↓ para elegir producto · Enter/F5 cantidad · +/- sumar/restar · F7 precio · Supr quitar · Esc terminar.</div>
	<div class="maxpos-edit-banner-actions">
		<button type="button" class="maxpos-mini-btn" onclick="MaxPosOpenWeight()">Enter / F5 Cant/Peso</button>
		<button type="button" class="maxpos-mini-btn" onclick="MaxPosOpenScale()">F8 Báscula</button>
		<button type="button" class="maxpos-mini-btn" onclick="MaxPosOpenPrice()">F7 Precio</button>
		<button type="button" class="maxpos-mini-btn danger" onclick="MaxPosDeleteSelectedLine()">Supr Quitar</button>
		<button type="button" class="maxpos-mini-btn close-edit" onclick="MaxPosToggleEditMode(false)">Esc / F4 Listo</button>
	</div>
</div>

<div id="maxpos-shortcut-bar" style="display:none;"></div>

<!-- Modal F12: Buscar Producto (con Lista 1 Detal y Lista 2 Mayorista) -->
<div id="MaxPosSearchModal" class="maxpos-overlay" role="dialog" aria-modal="true">
	<div class="maxpos-dialog" style="max-width:820px;">
		<div class="maxpos-dialog-header">
			<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
				<span>🔍 Buscar producto (F12)</span>
				<div class="maxpos-list-switch" style="border-width:1px;padding:1px;">
					<button type="button" id="maxpos-f12-l1" class="maxpos-list-opt active-detal" style="padding:3px 8px;font-size:11.5px;" onclick="MaxPosSwitchPriceList(1)">Lista 1: DETAL</button>
					<button type="button" id="maxpos-f12-l2" class="maxpos-list-opt" style="padding:3px 8px;font-size:11.5px;" onclick="MaxPosSwitchPriceList(2)">Lista 2: MAYORISTA</button>
				</div>
			</div>
			<button type="button" class="maxpos-dialog-close" onclick="MaxPosCloseModals()">&times;</button>
		</div>
		<div class="maxpos-dialog-body">
			<input type="text" id="maxpos-search-input" class="maxpos-input" placeholder="Escribe nombre, referencia, código de barras o 5*código para agregar 5 und..." autocomplete="off">
			<div id="maxpos-search-results">
				<table class="maxpos-search-table">
					<thead>
						<tr>
							<th>Ref</th>
							<th>Producto</th>
							<th>Código barras</th>
							<th style="text-align:right;">Lista 1 (Detal)</th>
							<th style="text-align:right;">Lista 2 (Mayorista)</th>
						</tr>
					</thead>
					<tbody id="maxpos-search-tbody"></tbody>
				</table>
			</div>
			<div class="maxpos-hint">Usa <b>↑ / ↓</b> y <b>Enter</b> para agregar al ticket (o escribe <b>5*código</b>). <b>F2</b> cambia entre <b>Lista 1 Detal</b> y <b>Lista 2 Mayorista</b>. <b>Esc</b> cierra.</div>
		</div>
	</div>
</div>

<!-- Modal F5: Peso en Gramos (2000 = 2 kg) o Cantidad Manual -->
<div id="MaxPosWeightModal" class="maxpos-overlay" role="dialog" aria-modal="true">
	<div class="maxpos-dialog compact" style="max-width:500px;">
		<div class="maxpos-dialog-header">
			<span>⚖️ Peso (Gramos ➜ kg) / Cantidad (F5)</span>
			<button type="button" class="maxpos-dialog-close" onclick="MaxPosCloseModals()">&times;</button>
		</div>
		<div class="maxpos-dialog-body">
			<div id="maxpos-weight-prod" class="maxpos-prod-badge"></div>
			<div class="maxpos-wmode-bar">
				<button type="button" id="maxpos-wm-grams" class="maxpos-wmode-btn active-g" onclick="MaxPosSetWeightMode('grams')">⚖️ Gramos (ej: 2000 = 2 kg)</button>
				<button type="button" id="maxpos-wm-units" class="maxpos-wmode-btn" onclick="MaxPosSetWeightMode('units')">📦 Unidades / kg directos</button>
			</div>
			<input type="text" id="maxpos-weight-input" class="maxpos-input" inputmode="decimal" placeholder="Ej: 2000 (son 2 kg), 500 (0.5 kg) o 1.5" autocomplete="off">
			<div id="maxpos-weight-preview" class="maxpos-wpreview">Escribe el peso en gramos (ej: 2000 ➜ 2.000 kg)</div>
			<div id="maxpos-quick-grams-wrap">
				<div style="font-size:11.5px;font-weight:700;color:#166534;margin-bottom:4px;">Pesos rápidos en gramos (se convierten a kg):</div>
				<div class="maxpos-quick-weights">
					<button type="button" class="maxpos-quick-btn" onclick="MaxPosApplyExactQty(0.25)">250 g (0.25 kg)</button>
					<button type="button" class="maxpos-quick-btn" onclick="MaxPosApplyExactQty(0.5)">500 g (0.5 kg)</button>
					<button type="button" class="maxpos-quick-btn" onclick="MaxPosApplyExactQty(0.75)">750 g</button>
					<button type="button" class="maxpos-quick-btn" onclick="MaxPosApplyExactQty(1)">1000 g (1 kg)</button>
					<button type="button" class="maxpos-quick-btn" onclick="MaxPosApplyExactQty(1.5)">1500 g (1.5 kg)</button>
					<button type="button" class="maxpos-quick-btn" onclick="MaxPosApplyExactQty(2)">2000 g (2 kg)</button>
					<button type="button" class="maxpos-quick-btn" onclick="MaxPosApplyExactQty(2.5)">2500 g (2.5 kg)</button>
					<button type="button" class="maxpos-quick-btn" onclick="MaxPosApplyExactQty(3)">3000 g (3 kg)</button>
				</div>
			</div>
			<div id="maxpos-quick-units-wrap">
				<div style="font-size:11.5px;font-weight:700;color:#1e3a8a;margin-bottom:4px;">Unidades rápidas:</div>
				<div class="maxpos-quick-weights">
					<button type="button" class="maxpos-quick-btn" onclick="MaxPosApplyExactQty(1)">1</button>
					<button type="button" class="maxpos-quick-btn" onclick="MaxPosApplyExactQty(2)">2</button>
					<button type="button" class="maxpos-quick-btn" onclick="MaxPosApplyExactQty(3)">3</button>
					<button type="button" class="maxpos-quick-btn" onclick="MaxPosApplyExactQty(4)">4</button>
					<button type="button" class="maxpos-quick-btn" onclick="MaxPosApplyExactQty(5)">5</button>
					<button type="button" class="maxpos-quick-btn" onclick="MaxPosApplyExactQty(6)">6</button>
					<button type="button" class="maxpos-quick-btn" onclick="MaxPosApplyExactQty(10)">10</button>
					<button type="button" class="maxpos-quick-btn" onclick="MaxPosApplyExactQty(12)">12</button>
					<button type="button" class="maxpos-quick-btn" onclick="MaxPosApplyExactQty(24)">24</button>
				</div>
			</div>
			<div id="maxpos-weight-error" class="maxpos-error"></div>
			<div class="maxpos-hint">En <b>Gramos</b>: <code>2000</code> = <b>2.000 kg</b>, <code>500</code> = <b>0.500 kg</b>, <code>1.5</code> = <b>1.500 kg</b>. Si presionas <b>Enter vacío</b> deja 1.000 kg.</div>
			<div class="maxpos-dialog-actions">
				<button type="button" class="maxpos-btn-secondary" onclick="MaxPosOpenScale()" title="Leer peso directo desde báscula electrónica COM/USB">Báscula (F8)</button>
				<button type="button" class="maxpos-btn-cancel" onclick="MaxPosCloseModals()">Cancelar (Esc)</button>
				<button type="button" class="maxpos-btn-primary" onclick="MaxPosSubmitWeight()">Aplicar al ticket (Enter)</button>
			</div>
		</div>
	</div>
</div>

<!-- Modal F9: Ventas en Espera ("Parquear Ticket") -->
<div id="MaxPosHoldModal" class="maxpos-overlay" role="dialog" aria-modal="true">
	<div class="maxpos-dialog compact" style="max-width:560px;">
		<div class="maxpos-dialog-header" style="background:#5b21b6;">
			<span>⏸️ Ventas en Espera / Parquear Ticket (F9)</span>
			<button type="button" class="maxpos-dialog-close" onclick="MaxPosCloseModals()">&times;</button>
		</div>
		<div class="maxpos-dialog-body">
			<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:12px;flex-wrap:wrap;">
				<div style="font-size:13px;color:#334155;">Ticket actual en pantalla: <b id="maxpos-current-place-lbl">Caja #0</b></div>
				<button type="button" class="maxpos-btn-primary" style="background:#7c3aed;" onclick="MaxPosParkCurrentSale()">⏸️ Parquear esta venta y abrir nueva</button>
			</div>
			<div style="max-height:280px;overflow-y:auto;border:1px solid #cbd5e1;border-radius:6px;">
				<table class="maxpos-search-table">
					<thead>
						<tr>
							<th>Ticket</th>
							<th>Cliente / Lista</th>
							<th style="text-align:right;">Ítems</th>
							<th style="text-align:right;">Total</th>
							<th></th>
						</tr>
					</thead>
					<tbody id="maxpos-hold-tbody">
						<tr><td colspan="5" style="text-align:center;color:#64748b;padding:16px;">Cargando...</td></tr>
					</tbody>
				</table>
			</div>
			<div class="maxpos-dialog-actions">
				<button type="button" class="maxpos-btn-cancel" onclick="MaxPosCloseModals()">Cerrar (Esc)</button>
			</div>
		</div>
	</div>
</div>

<!-- Modal F8: Peso Electrónico (Báscula COM / USB) -->
<div id="MaxPosScaleModal" class="maxpos-overlay" role="dialog" aria-modal="true">
	<div class="maxpos-dialog compact">
		<div class="maxpos-dialog-header teal">
			<span>⚖️ Peso electrónico - Báscula (F8)</span>
			<button type="button" class="maxpos-dialog-close" onclick="MaxPosCloseModals()">&times;</button>
		</div>
		<div class="maxpos-dialog-body">
			<div id="maxpos-scale-prod" class="maxpos-prod-badge"></div>
			<div id="maxpos-scale-lcd" class="maxpos-scale-lcd">0.000 kg</div>
			<div class="maxpos-scale-row">
				<button type="button" class="maxpos-btn-secondary" onclick="MaxPosConnectScale()">🔌 Conectar báscula (COM/USB)</button>
				<button type="button" class="maxpos-quick-btn" onclick="MaxPosRequestScaleReading()">🔄 Leer peso</button>
				<select id="maxpos-scale-baud" style="padding:6px;border-radius:4px;border:1px solid #cbd5e1;font-size:12px;">
					<option value="9600">9600 bps</option>
					<option value="4800">4800 bps</option>
					<option value="2400">2400 bps</option>
					<option value="19200">19200 bps</option>
					<option value="115200">115200 bps</option>
				</select>
			</div>
			<div class="maxpos-scale-row">
				<span id="maxpos-scale-status" class="maxpos-scale-status">Báscula en espera (COM / USB teclado)</span>
			</div>
			<input type="text" id="maxpos-scale-input" class="maxpos-input" inputmode="decimal" placeholder="Lectura automática de báscula (kg)..." autocomplete="off">
			<div id="maxpos-scale-error" class="maxpos-error"></div>
			<div class="maxpos-hint">Conecta tu báscula serial (COM1/USB) una sola vez o recibe directo desde báscula USB-teclado. Presiona <b>Enter</b> para aplicar el peso al ticket.</div>
			<div class="maxpos-dialog-actions">
				<button type="button" class="maxpos-btn-cancel" onclick="MaxPosCloseModals()">Cancelar (Esc)</button>
				<button type="button" class="maxpos-btn-primary" onclick="MaxPosSubmitScale()">Aplicar peso electrónico (Enter)</button>
			</div>
		</div>
	</div>
</div>

<!-- Modal F7: Cambiar Precio (Libre: mayor o menor, sin bloqueo) -->
<div id="MaxPosPriceModal" class="maxpos-overlay" role="dialog" aria-modal="true">
	<div class="maxpos-dialog compact">
		<div class="maxpos-dialog-header">
			<span>Cambiar precio en caja (F7)</span>
			<button type="button" class="maxpos-dialog-close" onclick="MaxPosCloseModals()">&times;</button>
		</div>
		<div class="maxpos-dialog-body">
			<div id="maxpos-price-prod" class="maxpos-prod-badge"></div>
			<div class="maxpos-mode-pills" style="margin-bottom:8px;">
				<button type="button" id="maxpos-pmode-unit" class="maxpos-mode-pill active" onclick="MaxPosSetPriceMode('unit')">Precio Unitario</button>
				<button type="button" id="maxpos-pmode-total" class="maxpos-mode-pill" onclick="MaxPosSetPriceMode('total')">Total de la Línea</button>
			</div>
			<input type="text" id="maxpos-price-input" class="maxpos-input" inputmode="decimal" placeholder="Nuevo precio en COP (ej: 4000)" autocomplete="off" oninput="MaxPosUpdatePricePreview()">
			<div id="maxpos-price-preview" class="maxpos-live-preview">Escribe cualquier precio (mayor o menor) y presiona Enter.</div>
			<?php if ($user->admin || $user->hasRight('produit', 'creer')): ?>
			<label style="display:flex;align-items:center;gap:7px;margin-top:8px;font-size:12.5px;font-weight:700;color:#27272a;cursor:pointer;">
				<input type="checkbox" id="maxpos-price-save-cat"> Guardar también como precio fijo en el catálogo (lista actual)
			</label>
			<?php endif; ?>
			<div id="maxpos-price-error" class="maxpos-error"></div>
			<div class="maxpos-dialog-actions">
				<button type="button" class="maxpos-btn-cancel" onclick="MaxPosCloseModals()">Cancelar (Esc)</button>
				<button type="button" class="maxpos-btn-primary" onclick="MaxPosSubmitPrice()">Aplicar precio (Enter)</button>
			</div>
		</div>
	</div>
</div>

<!-- Modal F6: Nombre / Alias de la Factura o Pedido en Caja -->
<div id="MaxPosNameModal" class="maxpos-overlay" role="dialog" aria-modal="true">
	<div class="maxpos-dialog" style="max-width:440px;">
		<div class="maxpos-dialog-header">
			<span>✏️ Nombre en esta Factura / Pedido (F6)</span>
			<button type="button" class="maxpos-dialog-close" onclick="MaxPosCloseModals()">&times;</button>
		</div>
		<div class="maxpos-dialog-body">
			<div id="maxpos-name-caja-lbl" class="maxpos-prod-badge" style="margin-bottom:10px;">Caja 1</div>
			<label for="maxpos-name-input" style="font-size:13px;font-weight:700;color:#27272a;display:block;margin-bottom:6px;">Nombre del cliente o pedido (sale en la pestaña de la caja y en la tirilla):</label>
			<input type="text" id="maxpos-name-input" class="maxpos-input" maxlength="80" placeholder="Ej: Jise, Doña María, Tanque del agua..." autocomplete="off" onkeydown="if(event.key==='Enter'){event.preventDefault();event.stopPropagation();MaxPosSaveInvoiceName();}">
			<div id="maxpos-name-error" class="maxpos-error"></div>
			<div class="maxpos-dialog-actions">
				<button type="button" class="maxpos-btn-secondary" onclick="MaxPosSaveInvoiceName('')" title="Borrar nombre de esta factura">Quitar nombre</button>
				<button type="button" class="maxpos-btn-cancel" onclick="MaxPosCloseModals()">Cancelar (Esc)</button>
				<button type="button" class="maxpos-btn-primary" onclick="MaxPosSaveInvoiceName()">Guardar (Enter)</button>
			</div>
		</div>
	</div>
</div>

<!-- Modal Cobrar y Facturar en Caja (Intro / Av Pág) -->
<div id="MaxPosCheckoutModal" class="maxpos-overlay" role="dialog" aria-modal="true">
	<div class="maxpos-dialog checkout">
		<div class="maxpos-dialog-header green">
			<span>💰 Cobrar y Facturar en Caja (Intro)</span>
			<button type="button" class="maxpos-dialog-close" onclick="MaxPosCloseModals()">&times;</button>
		</div>
		<div class="maxpos-dialog-body">
			<div id="maxpos-checkout-meta" class="maxpos-prod-badge"></div>
			<div class="maxpos-pay-summary">
				<div class="maxpos-pay-box total">
					<div class="maxpos-pay-box-label">Total a Pagar</div>
					<div id="maxpos-checkout-total" class="maxpos-pay-box-val">$ 0</div>
				</div>
				<div id="maxpos-checkout-change-box" class="maxpos-pay-box change">
					<div id="maxpos-checkout-change-label" class="maxpos-pay-box-label">Vuelto / Cambio</div>
					<div id="maxpos-checkout-change" class="maxpos-pay-box-val">$ 0</div>
				</div>
			</div>

			<div class="maxpos-pay-methods">
				<button type="button" class="maxpos-method-btn active" data-pay="LIQ" onclick="MaxPosSelectPayMethod('LIQ')">💵 Efectivo</button>
				<button type="button" class="maxpos-method-btn" data-pay="CB" onclick="MaxPosSelectPayMethod('CB')">💳 Tarjeta</button>
				<button type="button" class="maxpos-method-btn" data-pay="VIR" onclick="MaxPosSelectPayMethod('VIR')">📱 Transf. / Nequi</button>
				<button type="button" class="maxpos-method-btn" data-pay="MIXED" onclick="MaxPosSelectPayMethod('MIXED')">🔀 Pago Mixto</button>
				<button type="button" class="maxpos-method-btn" data-pay="delayed" onclick="MaxPosSelectPayMethod('delayed')">📝 Crédito / Fiado</button>
			</div>

			<div id="maxpos-mixed-box" class="maxpos-mixed-box">
				<div style="font-size:12px;font-weight:800;color:#1e3a8a;margin-bottom:6px;">🔀 Pago Mixto (Efectivo + Tarjeta / Transferencia)</div>
				<div class="maxpos-mixed-grid">
					<div>
						<label style="font-size:11.5px;font-weight:700;display:block;margin-bottom:3px;">Parte en Efectivo (COP)</label>
						<input type="text" id="maxpos-mix-cash" class="maxpos-input" style="margin:0;padding:7px;font-size:15px;" inputmode="decimal" placeholder="Ej: 10000" oninput="MaxPosRecalcMixed('cash')">
					</div>
					<div>
						<label style="font-size:11.5px;font-weight:700;display:block;margin-bottom:3px;">Segundo Medio</label>
						<select id="maxpos-mix-code" style="width:100%;padding:8px;border:1px solid #94a3b8;border-radius:6px;font-weight:700;">
							<option value="VIR">📱 Transf. / Nequi</option>
							<option value="CB">💳 Tarjeta / Datáfono</option>
						</select>
					</div>
					<div>
						<label style="font-size:11.5px;font-weight:700;display:block;margin-bottom:3px;">Valor Electrónico (COP)</label>
						<input type="text" id="maxpos-mix-other" class="maxpos-input" style="margin:0;padding:7px;font-size:15px;" inputmode="decimal" placeholder="Resto" oninput="MaxPosRecalcMixed('other')">
					</div>
				</div>
			</div>

			<div id="maxpos-credit-box" class="maxpos-credit-box">
				<div style="font-size:12px;font-weight:800;color:#111111;margin-bottom:6px;">Cliente para Crédito / Fiado (se guarda en Cartera — NO suma a ventas hoy hasta que pague)</div>
				<select id="maxpos-credit-sel" style="width:100%;padding:8px;border:1px solid #d4d4d8;border-radius:6px;font-size:13.5px;font-weight:700;margin-bottom:7px;background:#fff;color:#111;" onchange="if(this.value!='0'){$('#maxpos-credit-new-name').val('');}">
					<option value="0">— Seleccionar cliente registrado —</option>
				</select>
				<div style="display:grid;grid-template-columns:1.4fr 1fr;gap:7px;">
					<input type="text" id="maxpos-credit-new-name" class="maxpos-input" style="font-size:13.5px;padding:7px 9px;" placeholder="O crear cliente nuevo (ej: Don Pedro)" autocomplete="off">
					<input type="text" id="maxpos-credit-new-phone" class="maxpos-input" style="font-size:13.5px;padding:7px 9px;" placeholder="Teléfono (opcional)" autocomplete="off">
				</div>
			</div>

			<div id="maxpos-single-pay-wrap">
			<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px;flex-wrap:wrap;">
				<label for="maxpos-pay-received" style="font-size:13px;font-weight:700;color:#334155;">Recibido del cliente (COP) — vacío = exacto:</label>
				<div style="display:flex;align-items:center;gap:5px;">
					<label for="maxpos-pay-date" style="font-size:12px;font-weight:700;color:#475569;">📅 Fecha factura:</label>
					<input type="date" id="maxpos-pay-date" value="<?php echo date('Y-m-d'); ?>" style="padding:4px 7px;border:1px solid #94a3b8;border-radius:5px;font-size:13px;font-weight:700;">
				</div>
			</div>
			<input type="text" id="maxpos-pay-received" class="maxpos-input" inputmode="decimal" placeholder="Ej: 50000 (Enter = pago exacto)" autocomplete="off">

			<div class="maxpos-quick-weights">
				<button type="button" class="maxpos-quick-btn" onclick="MaxPosSetCashAmount('exact')">Exacto</button>
				<button type="button" class="maxpos-quick-btn" onclick="MaxPosSetCashAmount(2000)">$ 2.000</button>
				<button type="button" class="maxpos-quick-btn" onclick="MaxPosSetCashAmount(5000)">$ 5.000</button>
				<button type="button" class="maxpos-quick-btn" onclick="MaxPosSetCashAmount(10000)">$ 10.000</button>
				<button type="button" class="maxpos-quick-btn" onclick="MaxPosSetCashAmount(20000)">$ 20.000</button>
				<button type="button" class="maxpos-quick-btn" onclick="MaxPosSetCashAmount(50000)">$ 50.000</button>
				<button type="button" class="maxpos-quick-btn" onclick="MaxPosSetCashAmount(100000)">$ 100.000</button>
				<button type="button" class="maxpos-quick-btn" onclick="MaxPosSetCashAmount('clear')">Limpiar</button>
			</div>
			</div>

			<div id="maxpos-checkout-error" class="maxpos-error"></div>
			<div class="maxpos-hint">Presiona <b>Intro (Enter)</b> o <b>Av Pág</b> para registrar la factura en caja, descontar inventario y abrir la <b>vista previa del ticket</b>. <a href="javascript:void(0)" onclick="MaxPosOpenClassicPay()" style="color:#1f3b5c;font-weight:700;margin-left:6px;">Pago dividido / clásico</a></div>
			<div class="maxpos-dialog-actions">
				<button type="button" class="maxpos-btn-cancel" onclick="MaxPosCloseModals()">Cancelar (Esc)</button>
				<button type="button" id="maxpos-checkout-confirm-btn" class="maxpos-btn-primary" onclick="MaxPosConfirmCheckout()">✅ Facturar y Ver Ticket (Intro)</button>
			</div>
		</div>
	</div>
</div>

<!-- Modal Vista Previa del Ticket e Impresión (Av Pág) -->
<div id="MaxPosReceiptModal" class="maxpos-overlay" role="dialog" aria-modal="true">
	<div class="maxpos-dialog receipt">
		<div class="maxpos-dialog-header green">
			<span id="maxpos-receipt-title">🧾 Vista previa del ticket</span>
			<button type="button" class="maxpos-dialog-close" onclick="MaxPosFinishAndNewSale()">&times;</button>
		</div>
		<div class="maxpos-dialog-body">
			<div id="maxpos-receipt-banner" class="maxpos-receipt-banner" style="display:none;"></div>
			<div class="maxpos-receipt-frame-wrap">
				<iframe id="maxpos-receipt-iframe" src="about:blank" title="Vista previa del ticket"></iframe>
			</div>
			<div class="maxpos-hint" id="maxpos-receipt-hint">Revisa el ticket arriba. Presiona <b>Av Pág</b> o <b>Intro</b> para imprimir, o <b>Esc</b> para cerrar y pasar a una nueva venta.</div>
			<div class="maxpos-dialog-actions">
				<a id="maxpos-receipt-letter-link" class="maxpos-btn-secondary" href="#" target="_blank" style="display:none;">Carta (PDF)</a>
				<a id="maxpos-receipt-card-link" class="maxpos-btn-secondary" href="#" target="_blank" style="display:none;">Dolibarr</a>
				<button type="button" id="maxpos-receipt-browser-btn" class="maxpos-btn-secondary" onclick="MaxPosPrintReceiptBrowser()" title="Abrir ventana de impresión del navegador">Navegador</button>
				<button type="button" class="maxpos-btn-cancel" onclick="MaxPosFinishAndNewSale()">Nueva Venta (Esc)</button>
				<button type="button" id="maxpos-receipt-print-btn" class="maxpos-btn-primary" onclick="MaxPosPrintCurrentReceipt()">Imprimir Tirilla (Av Pág)</button>
			</div>
		</div>
	</div>
</div>

<script>
(function() {
	var maxposSearchTimer = null;
	var maxposResults = [];
	var maxposActiveIdx = 0;
	var maxposToastTimer = null;

	// Modo Edición global (leído también por invoice.php)
	window.maxposEditMode = false;
	window.maxposEditedLineId = 0;
	window.maxposActivePriceLevel = 1; // 1 = Lista 1 DETAL, 2 = Lista 2 MAYORISTA
	var maxposScanBuf = '';
	var maxposScanLastTs = 0;

	function MaxPosBeep(ok) {
		try {
			var AudioCtx = window.AudioContext || window.webkitAudioContext;
			if (!AudioCtx) return;
			if (!window._maxposAudioCtx) window._maxposAudioCtx = new AudioCtx();
			var ctx = window._maxposAudioCtx;
			if (ctx.state === 'suspended') ctx.resume();
			var osc = ctx.createOscillator();
			var gain = ctx.createGain();
			osc.connect(gain);
			gain.connect(ctx.destination);
			osc.type = ok ? 'sine' : 'sawtooth';
			osc.frequency.setValueAtTime(ok ? 1180 : 240, ctx.currentTime);
			gain.gain.setValueAtTime(0.09, ctx.currentTime);
			gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + (ok ? 0.08 : 0.22));
			osc.start();
			osc.stop(ctx.currentTime + (ok ? 0.085 : 0.23));
		} catch (err) {}
	}

	function MaxPosRenderPriceListUI(level) {
		window.maxposActivePriceLevel = (level === 2) ? 2 : 1;
		var isMay = (window.maxposActivePriceLevel === 2);
		$('#maxpos-list-switch').toggleClass('is-mayor', isMay);
		$('#maxpos-btn-l1, #maxpos-f12-l1').toggleClass('active-detal', !isMay);
		$('#maxpos-btn-l2, #maxpos-f12-l2').toggleClass('active-mayor', isMay);
		$('#maxpos-lcd-box').toggleClass('is-mayor', isMay);
		$('#maxpos-lcd-level')
			.toggleClass('l1', !isMay)
			.toggleClass('l2', isMay)
			.text(isMay ? 'LISTA 2 · MAYORISTA' : 'LISTA 1 · DETAL');
		if ($('#MaxPosSearchModal').hasClass('open')) {
			MaxPosRenderSearchRows();
		}
	}

	window.MaxPosUpdateRegisterPanel = function() {
		var pl = String(place || '0');
		var st = maxposSlotState[pl] || { lines: 0, total_ttc: 0, price_level: window.maxposActivePriceLevel || 1, customer: 'Consumidor Final', invoice_name: '' };
		var invAlias = (st.invoice_name || '').trim();
		$('#maxpos-lcd-caja').text(invAlias ? (MaxPosPlaceLabel(pl) + ' · ' + invAlias) : MaxPosPlaceLabel(pl));
		$('#maxpos-lcd-total').text(MaxPosFormatCOP(st.total_ttc || 0));
		$('#maxpos-lcd-count').text((st.lines || 0) + ((st.lines === 1) ? ' producto' : ' productos'));
		var custShown = invAlias ? ('✏️ ' + invAlias) : ((st.customer && st.customer !== 'Consumidor Final') ? ('✏️ ' + st.customer) : '✏️ Nombre (F6)');
		$('#maxpos-lcd-customer').text(custShown);

		var $lines = $('.posinvoiceline');
		var $aiBox = $('#maxpos-active-item-box').toggleClass('editing', !!window.maxposEditMode);
		if (!$lines.length) {
			$('#maxpos-ai-mode-lbl').text(window.maxposEditMode ? 'MODO EDICIÓN' : 'PRODUCTO ACTIVO');
			$('#maxpos-ai-name').text('Escanea código de barras o pulsa F12');
			$('#maxpos-ai-qty').text('—');
			return;
		}
		var $cur = (window.maxposEditMode && window.maxposEditedLineId && $('#' + window.maxposEditedLineId).length)
			? $('#' + window.maxposEditedLineId)
			: $lines.last();
		var lbl = $cur.find('td:first').text().replace(/\s+/g, ' ').trim();
		var q = parseFloat($cur.attr('data-qty')) || 1;
		var isKg = parseInt($cur.attr('data-is-kg'), 10) === 1;
		var uTtc = parseFloat($cur.attr('data-unit-ttc')) || 0;
		$('#maxpos-ai-mode-lbl').text(window.maxposEditMode ? 'EDITANDO (↑/↓ + Enter)' : 'PRODUCTO ACTIVO');
		$('#maxpos-ai-name').text(lbl || 'Producto');
		$('#maxpos-ai-qty').text(q + (isKg ? ' kg' : ' und') + (uTtc > 0 ? (' · ' + MaxPosFormatCOP(uTtc) + (isKg ? '/kg' : ' c/u')) : ''));
	};

	window.MaxPosStepQty = function(delta) {
		var line = MaxPosGetTargetLine();
		if (!line) {
			MaxPosShowToast('Agrega primero un producto para cambiar su cantidad.');
			return;
		}
		var step = line.isKg ? (delta * 0.5) : delta;
		var nextQty = Math.round((line.qty + step) * 1000) / 1000;
		if (nextQty <= 0) {
			MaxPosShowToast('La cantidad mínima es mayor a 0. Usa Supr para quitar el producto.');
			return;
		}
		$('#poslines').load('invoice.php?action=updateqty&token=<?php echo currentToken(); ?>&place=' + encodeURIComponent(place) + '&idline=' + encodeURIComponent(line.id) + '&number=' + encodeURIComponent(nextQty), function() {
			MaxPosBeep(true);
			MaxPosUpdateRegisterPanel();
			if (!window.maxposEditMode && typeof setFocusOnSearchField === 'function') setFocusOnSearchField();
		});
	};

	window.MaxPosMoveEditSelection = function(delta) {
		var $lines = $('.posinvoiceline');
		if (!$lines.length) return;
		var curId = window.maxposEditedLineId || (typeof selectedline !== 'undefined' ? selectedline : '');
		var curIdx = -1;
		$lines.each(function(idx) {
			if (this.id == curId) curIdx = idx;
		});
		if (curIdx < 0) curIdx = $lines.length - 1;
		var nextIdx = (curIdx + delta + $lines.length) % $lines.length;
		var $next = $lines.eq(nextIdx);
		var nextId = $next.attr('id');
		if (!nextId) return;
		$('.posinvoiceline').removeClass('selected');
		$next.addClass('selected');
		selectedline = nextId;
		window.maxposEditedLineId = nextId;
		selectedtext = $next.find('td:first').html();
		if ($next[0] && $next[0].scrollIntoView) {
			$next[0].scrollIntoView({ block: 'nearest' });
		}
		window.MaxPosOnLineSelected(nextId);
		MaxPosUpdateRegisterPanel();
	};

	window.MaxPosClearCurrentDraft = function() {
		if (!$('.posinvoiceline').length) {
			MaxPosShowToast('Esta caja ya está vacía.');
			return;
		}
		if (!confirm('¿Vaciar todos los productos de ' + MaxPosPlaceLabel(place || '0') + '?')) return;
		if (typeof New === 'function') {
			New();
		} else {
			MaxPosResetActiveCajaNow();
		}
	};

	window.MaxPosReprintLastTicket = function() {
		MaxPosShowToast('Buscando última factura emitida...');
		$.getJSON('<?php echo DOL_URL_ROOT; ?>/custom/maxpos/api.php', {
			action: 'last_invoice',
			token: '<?php echo currentToken(); ?>'
		}, function(res) {
			if (!res || !res.ok || !res.id) {
				MaxPosShowToast((res && res.error) ? res.error : 'No hay facturas recientes para reimprimir.');
				return;
			}
			$.post('<?php echo DOL_URL_ROOT; ?>/custom/maxpos/api_print.php', {
				action: 'print_invoice',
				id: res.id,
				token: '<?php echo currentToken(); ?>'
			}, function(pr) {
				if (pr && pr.ok) {
					MaxPosShowToast('Reimpreso en POS-80C: ' + res.ref + ' ($ ' + Math.round(res.total_ttc || 0).toLocaleString('es-CO') + ')');
				} else {
					MaxPosShowToast('Impresora no respondió. Abriendo vista previa de ' + res.ref + '...');
					window.open('<?php echo DOL_URL_ROOT; ?>/custom/maxpos/invoice_print.php?id=' + res.id + '&format=ticket', '_blank');
				}
			}, 'json').fail(function() {
				window.open('<?php echo DOL_URL_ROOT; ?>/custom/maxpos/invoice_print.php?id=' + res.id + '&format=ticket', '_blank');
			});
		}).fail(function() {
			MaxPosShowToast('No se pudo consultar la última factura.');
		});
	};

	window.MaxPosOpenCashDrawer = function() {
		$.post('<?php echo DOL_URL_ROOT; ?>/custom/maxpos/api_print.php', {
			action: 'open_drawer',
			token: '<?php echo currentToken(); ?>'
		}, function(pr) {
			if (pr && pr.ok) {
				MaxPosShowToast('Cajón monedero abierto ✓');
			} else {
				MaxPosShowToast((pr && pr.error) ? pr.error : 'No se pudo enviar el pulso al cajón.');
			}
		}, 'json').fail(function() {
			MaxPosShowToast('Error comunicando con la impresora para abrir cajón.');
		});
	};

	var maxposSwitchingPriceList = false;
	window.MaxPosSwitchPriceList = function(targetLevel) {
		if (maxposSwitchingPriceList) return;
		maxposSwitchingPriceList = true;
		var lvl = (targetLevel === 2) ? 2 : 1;
		var curInvId = parseInt($('#invoiceid').val(), 10) || 0;
		$.post('<?php echo DOL_URL_ROOT; ?>/custom/maxpos/api.php', {
			action: 'switch_price_list',
			token: '<?php echo currentToken(); ?>',
			level: lvl,
			place: place || '0',
			invoiceid: curInvId
		}, function(res) {
			maxposSwitchingPriceList = false;
			if (!res || !res.ok) {
				MaxPosShowToast('No se pudo cambiar la lista de precios.');
				return;
			}
			MaxPosRenderPriceListUI(res.level);
			if (res.socid) {
				$('#thirdpartyid').val(res.socid);
				$('#idcustomer').val(res.socid);
			}
			if (res.soc_name && $('#customer').length) {
				$('#customer').text(res.soc_name);
			}
			MaxPosBeep(true);
			$('#poslines').load('invoice.php?place=' + encodeURIComponent(place || '0') + (res.invoiceid ? '&invoiceid=' + encodeURIComponent(res.invoiceid) : ''), function() {
				if (typeof setFocusOnSearchField === 'function' && !$('#MaxPosSearchModal').hasClass('open')) {
					setFocusOnSearchField();
				}
			});
			var extra = res.updated_lines > 0 ? (' · ' + res.updated_lines + ' línea(s) recalculada(s)') : '';
			MaxPosShowToast((lvl === 2 ? '⭐ ' : '🏷️ ') + res.level_name + ' ACTIVA' + extra);
		}, 'json').fail(function() {
			maxposSwitchingPriceList = false;
			MaxPosShowToast('⚠️ Sin conexión al cambiar lista de precios.');
		});
	};

	/* ===== Pistola de Código de Barras Inteligente (Exacto + N*código + Báscula) ===== */
	window.MaxPosScanBarcode = function(rawCode) {
		var code = String(rawCode || '').trim();
		if (!code) return;
		$.getJSON('<?php echo DOL_URL_ROOT; ?>/custom/maxpos/api.php', {
			action: 'pos_scan',
			token: '<?php echo currentToken(); ?>',
			code: code,
			level: window.maxposActivePriceLevel || 1
		}, function(res) {
			if (res && res.ok && res.product) {
				MaxPosBeep(true);
				var p = res.product;
				var isScaleBc = !!(p.from_scale_barcode || /^2[0-9]\d{10,11}$/.test(code));
				MaxPosAddProductToTicket({ rowid: p.rowid, qty: p.qty || 1, is_kg: !!p.is_kg, from_scale_barcode: isScaleBc });
				var qtyTxt = (p.qty && p.qty !== 1) ? (' × ' + p.qty) : '';
				MaxPosShowToast('✅ ' + p.label + qtyTxt + ' — ' + MaxPosFormatCOP(p.active_price));
			} else {
				MaxPosBeep(false);
				MaxPosShowToast('❌ Código no encontrado: ' + code + ' — Usa F12 para buscar por nombre.');
				$('#search').val(code).select();
			}
		}).fail(function() {
			MaxPosBeep(false);
		});
	};

	/* ===== Cajas / Ventas Flotantes Simultáneas (1 clic para cambiar y facturar cada una) ===== */
	var maxposOpenPlaces = ['0', '1', '2']; // 3 cajas iniciales siempre visibles (Caja 1, Caja 2, Caja 3)
	var maxposSlotState = {}; // place -> { lines, total_ttc, price_level, customer }
	var maxposWeightMode = 'grams'; // 'grams' | 'units'
	var maxposWeightTargetLine = null;

	function MaxPosPlaceLabel(pl) {
		var idx = parseInt(pl, 10);
		if (!isNaN(idx)) return 'Caja ' + (idx + 1);
		return 'Caja ' + pl;
	}

	window.MaxPosRenderFloatingCajas = function() {
		var $list = $('#maxpos-floating-list');
		if (!$list.length) return;
		var curP = String(place || '0');
		if (maxposOpenPlaces.indexOf(curP) === -1) {
			maxposOpenPlaces.push(curP);
		}
		// Sort numerically
		maxposOpenPlaces.sort(function(a, b) { return (parseInt(a, 10) || 0) - (parseInt(b, 10) || 0); });

		var html = '';
		for (var i = 0; i < maxposOpenPlaces.length; i++) {
			var pl = String(maxposOpenPlaces[i]);
			var st = maxposSlotState[pl] || { lines: 0, total_ttc: 0, price_level: 1, customer: 'Consumidor Final', invoice_name: '' };
			var isActive = (pl === curP);
			var hasItems = (st.lines > 0);
			var isL2 = (st.price_level === 2);
			var invAlias = (st.invoice_name || '').trim();
			var cls = 'maxpos-caja-tab' + (isActive ? ' active' : '') + (hasItems ? ' has-items' : '') + (isL2 ? ' is-mayor' : '');
			var numShortcut = (i < 9) ? 'Alt+' + (i + 1) : '';
			var infoHtml = hasItems
				? '<span class="maxpos-caja-tot">' + MaxPosFormatCOP(st.total_ttc) + '</span> <span style="font-size:11px;opacity:0.9;">(' + st.lines + ')</span>'
				: '<span class="maxpos-caja-empty">Libre</span>';
			var aliasHtml = invAlias
				? '<span style="max-width:95px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-weight:800;opacity:0.95;">· ' + MaxPosEscapeHtml(invAlias) + '</span>'
				: '';
			var closeBtn = (!hasItems && !invAlias && !isActive && parseInt(pl, 10) >= 3)
				? '<span class="maxpos-caja-close" title="Cerrar pestaña vacía" onclick="event.stopPropagation();MaxPosCloseFloatingCaja(\'' + MaxPosEscapeHtml(pl) + '\')">&times;</span>'
				: '';

			html += '<button type="button" class="' + cls + '" onclick="MaxPosSwitchFloatingCaja(\'' + MaxPosEscapeHtml(pl) + '\')" ondblclick="event.stopPropagation();MaxPosOpenInvoiceName(\'' + MaxPosEscapeHtml(pl) + '\')" title="' + MaxPosEscapeHtml(MaxPosPlaceLabel(pl) + (invAlias ? (' · ' + invAlias) : '') + ' (' + numShortcut + ') — Doble clic o F6 para cambiar nombre') + '">'
				+ '<span>🛒 ' + MaxPosEscapeHtml(MaxPosPlaceLabel(pl)) + '</span>'
				+ aliasHtml
				+ '<span class="maxpos-caja-lvl ' + (isL2 ? 'l2' : '') + '">' + (isL2 ? 'L2' : 'L1') + '</span>'
				+ infoHtml
				+ closeBtn
				+ '</button>';
		}
		$list.html(html);
	};

	window.MaxPosOpenInvoiceName = function(targetPlace) {
		var pl = String(targetPlace != null ? targetPlace : (place || '0'));
		if (pl !== String(place || '0')) {
			MaxPosSwitchFloatingCaja(pl);
		}
		var st = maxposSlotState[pl] || {};
		MaxPosCloseModals();
		$('#maxpos-name-caja-lbl').text(MaxPosPlaceLabel(pl) + (st.lines > 0 ? (' · ' + st.lines + ' producto(s) · ' + MaxPosFormatCOP(st.total_ttc || 0)) : ' · Caja libre'));
		$('#maxpos-name-error').hide().text('');
		$('#maxpos-name-input').val(st.invoice_name || '');
		$('#MaxPosNameModal').addClass('open');
		setTimeout(function() {
			var inp = document.getElementById('maxpos-name-input');
			if (inp) { inp.focus(); inp.select(); }
		}, 40);
	};

	window.MaxPosSaveInvoiceName = function(forcedVal) {
		var pl = String(place || '0');
		var val = (forcedVal !== undefined) ? String(forcedVal) : String($('#maxpos-name-input').val() || '');
		val = val.replace(/\s+/g, ' ').trim();
		$.post('<?php echo DOL_URL_ROOT; ?>/custom/maxpos/api.php', {
			action: 'pos_set_invoice_name',
			token: '<?php echo currentToken(); ?>',
			place: pl,
			invoiceid: $('#invoiceid').val() || invoiceid || 0,
			name: val
		}, function(res) {
			if (!res || !res.ok) {
				$('#maxpos-name-error').text((res && res.error) ? res.error : 'No se pudo guardar el nombre.').show();
				return;
			}
			if (!maxposSlotState[pl]) {
				maxposSlotState[pl] = { lines: 0, total_ttc: 0, price_level: window.maxposActivePriceLevel || 1, customer: 'Consumidor Final', invoice_name: '' };
			}
			maxposSlotState[pl].invoice_name = res.name || '';
			if (res.id && !$('#invoiceid').val()) {
				$('#invoiceid').val(res.id);
				invoiceid = res.id;
			}
			MaxPosCloseModals();
			MaxPosRenderFloatingCajas();
			MaxPosUpdateRegisterPanel();
			MaxPosBeep(true);
			MaxPosShowToast(res.name ? ('✏️ Nombre guardado en ' + MaxPosPlaceLabel(pl) + ': ' + res.name) : ('Nombre quitado de ' + MaxPosPlaceLabel(pl)));
			if (typeof setFocusOnSearchField === 'function') setFocusOnSearchField();
		}, 'json').fail(function() {
			$('#maxpos-name-error').text('Error de conexión guardando el nombre.').show();
		});
	};

	window.MaxPosOnInvoiceLoaded = function(info) {
		if (!info) return;
		var pl = String(info.place != null ? info.place : (place || '0'));
		if (maxposOpenPlaces.indexOf(pl) === -1) {
			maxposOpenPlaces.push(pl);
		}
		var isDraft = (parseInt(info.status, 10) === 0);
		maxposSlotState[pl] = {
			lines: isDraft ? (parseInt(info.lines, 10) || 0) : 0,
			total_ttc: isDraft ? (parseFloat(info.total_ttc) || 0) : 0,
			price_level: parseInt(info.price_level, 10) === 2 ? 2 : 1,
			customer: info.soc_name || 'Consumidor Final',
			invoice_name: isDraft ? (info.invoice_name || '') : ''
		};
		if (pl === String(place || '0')) {
			MaxPosRenderPriceListUI(maxposSlotState[pl].price_level);
			if (info.socid) {
				$('#thirdpartyid').val(info.socid);
				$('#idcustomer').val(info.socid);
			}
			if (info.soc_name && $('#customer').length) {
				$('#customer').text(info.soc_name);
			}
		}
		MaxPosRenderFloatingCajas();
		MaxPosUpdateRegisterPanel();
	};

	window.MaxPosRefreshHoldBadge = function() {
		$.getJSON('<?php echo DOL_URL_ROOT; ?>/custom/maxpos/api.php', {
			action: 'list_parked_tickets',
			token: '<?php echo currentToken(); ?>'
		}, function(res) {
			if (!res || !res.ok) return;
			var items = res.items || [];
			var seen = {};
			for (var i = 0; i < items.length; i++) {
				var it = items[i];
				var pl = String(it.place);
				seen[pl] = true;
				if (maxposOpenPlaces.indexOf(pl) === -1) maxposOpenPlaces.push(pl);
				maxposSlotState[pl] = {
					lines: parseInt(it.lines, 10) || 0,
					total_ttc: parseFloat(it.total_ttc) || 0,
					price_level: parseInt(it.price_level, 10) === 2 ? 2 : 1,
					customer: it.customer || 'Consumidor Final',
					invoice_name: it.invoice_name || ''
				};
			}
			// Clear stale slots that are no longer open drafts in DB
			for (var k in maxposSlotState) {
				if (Object.prototype.hasOwnProperty.call(maxposSlotState, k) && !seen[k]) {
					maxposSlotState[k].lines = 0;
					maxposSlotState[k].total_ttc = 0;
					maxposSlotState[k].invoice_name = '';
				}
			}
			MaxPosRenderFloatingCajas();
			MaxPosUpdateRegisterPanel();
		});
	};

	window.MaxPosSwitchFloatingCaja = function(targetPlace) {
		var pl = String(targetPlace);
		if (maxposOpenPlaces.indexOf(pl) === -1) maxposOpenPlaces.push(pl);
		place = pl;
		invoiceid = 0;
		selectedline = 0;
		MaxPosCloseModals();
		MaxPosToggleEditMode(false);
		$('#invoiceid').val('');
		try {
			if (window.history && window.history.replaceState) {
				window.history.replaceState(null, '', 'index.php?place=' + encodeURIComponent(pl));
			}
		} catch (e) {}
		var st = maxposSlotState[pl] || { price_level: 1 };
		MaxPosRenderPriceListUI(st.price_level || 1);
		MaxPosRenderFloatingCajas();
		$('#poslines').load('invoice.php?place=' + encodeURIComponent(pl), function() {
			MaxPosRefreshHoldBadge();
			MaxPosBeep(true);
			MaxPosShowToast('🛒 Activa: ' + MaxPosPlaceLabel(pl) + ' (' + (window.maxposActivePriceLevel === 2 ? 'Lista 2 MAYORISTA' : 'Lista 1 DETAL') + ') — Lector listo');
			if (typeof ClearSearch === 'function') ClearSearch(false);
		});
	};

	window.MaxPosOpenNewBrowserTab = function() {
		var curPl = String(place || '0');
		var nextIdx = 0;
		// Pick first free slot that has no items and is not the current tab
		while (nextIdx < 15) {
			var cand = String(nextIdx);
			var st = maxposSlotState[cand];
			if (cand !== curPl && (!st || st.lines === 0)) break;
			nextIdx++;
		}
		window.open('index.php?place=' + encodeURIComponent(String(nextIdx)), '_blank');
	};

	window.MaxPosAddFloatingCaja = function() {
		var nextIdx = 0;
		while (maxposOpenPlaces.indexOf(String(nextIdx)) !== -1 && nextIdx < 15) {
			nextIdx++;
		}
		var newPl = String(nextIdx);
		maxposOpenPlaces.push(newPl);
		maxposSlotState[newPl] = { lines: 0, total_ttc: 0, price_level: 1, customer: 'Consumidor Final' };
		MaxPosSwitchFloatingCaja(newPl);
	};

	window.MaxPosCloseFloatingCaja = function(pl) {
		var idx = maxposOpenPlaces.indexOf(String(pl));
		if (idx !== -1) maxposOpenPlaces.splice(idx, 1);
		delete maxposSlotState[String(pl)];
		MaxPosRenderFloatingCajas();
		MaxPosUpdateRegisterPanel();
	};

	window.MaxPosOpenHoldModal = function() {
		MaxPosAddFloatingCaja();
	};

	window.MaxPosParkCurrentSale = function() {
		MaxPosAddFloatingCaja();
	};

	window.MaxPosResumeTicket = function(targetPlace) {
		MaxPosSwitchFloatingCaja(targetPlace);
	};

	// Estado de Cobro y Ticket
	var maxposCheckoutInvoice = null;
	var maxposPayMethod = 'LIQ';
	var maxposPayBusy = false;
	var maxposLastReceiptId = 0;
	var maxposLastReceiptPaid = false;
	var maxposClassicCloseBill = (typeof window.CloseBill === 'function') ? window.CloseBill : null;

	// Estado de Báscula Electrónica (Web Serial)
	var maxposScalePort = null;
	var maxposScaleReader = null;
	var maxposScaleReading = false;
	var maxposScaleBuffer = '';
	var maxposScaleLastWeight = 0;
	var maxposScaleLastTs = 0;
	var maxposWeightAutoOpened = false;

	function MaxPosEscapeHtml(str) {
		return String(str == null ? '' : str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function MaxPosFormatCOP(val) {
		var n = Math.round(parseFloat(val) || 0);
		return '$ ' + n.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
	}

	function MaxPosParseCOP(raw) {
		var s = String(raw || '').trim().replace(/\$/g, '').replace(/\s+/g, '');
		if (s === '') return NaN;
		if (/^\d{1,3}(\.\d{3})+$/.test(s)) {
			s = s.replace(/\./g, '');
		} else if (/^\d{1,3}(,\d{3})+$/.test(s)) {
			s = s.replace(/,/g, '');
		} else {
			s = s.replace(',', '.');
		}
		return parseFloat(s);
	}

	function MaxPosParseScaleWeight(rawText) {
		var s = String(rawText || '').trim();
		if (!s) return NaN;
		var m = s.match(/([+-]?\d+(?:[.,]\d+)?)\s*(kg|k|g|gr|lb)?/i);
		if (!m) return NaN;
		var val = parseFloat(m[1].replace(',', '.'));
		if (isNaN(val)) return NaN;
		var unit = (m[2] || '').toLowerCase();
		if (unit === 'g' || unit === 'gr') {
			val = val / 1000.0;
		}
		return Math.abs(val);
	}

	window.MaxPosShowToast = function(msg) {
		var $t = $('#maxpos-toast');
		$t.text(msg).fadeIn(120);
		if (maxposToastTimer) clearTimeout(maxposToastTimer);
		maxposToastTimer = setTimeout(function() {
			$t.fadeOut(250);
		}, 3000);
	};

	window.MaxPosNotifyNeedEditMode = function() {
		MaxPosShowToast('⚠️ Por defecto F5, F7 y F8 modifican el ÚLTIMO producto. Activa el botón [Editar] primero para editar otra línea.');
	};

	window.MaxPosOnLineSelected = function(lineId) {
		if (!window.maxposEditMode) {
			MaxPosUpdateRegisterPanel();
			return;
		}
		var label = $('#' + lineId).find('td:first').text().replace(/\s+/g, ' ').trim();
		$('#maxpos-edit-banner-text').text('✏️ EDITANDO: ' + (label || ('Línea #' + lineId)) + ' — ↑/↓ cambiar producto · Enter/F5 cantidad · +/- sumar · F7 precio · Supr quitar · Esc terminar.');
		MaxPosUpdateRegisterPanel();
	};

	window.MaxPosToggleEditMode = function(forceState) {
		var next = (typeof forceState === 'boolean') ? forceState : !window.maxposEditMode;
		window.maxposEditMode = next;
		if (next) {
			if (document.activeElement && document.activeElement.id === 'search') {
				document.activeElement.blur();
			}
			$('body').addClass('maxpos-edit-mode');
			$('#maxpos-edit-toggle-btn').addClass('active').html('<kbd>F4</kbd><span>✏️ Editando...</span>');
			$('#maxpos-edit-banner').addClass('open');
			var cur = (typeof selectedline !== 'undefined' && selectedline && $('#' + selectedline).length) ? selectedline : $('.posinvoiceline').last().attr('id');
			if (cur) {
				window.maxposEditedLineId = cur;
				window.MaxPosOnLineSelected(cur);
			} else {
				$('#maxpos-edit-banner-text').text('✏️ MODO EDICIÓN ACTIVO — No hay productos aún en el ticket.');
			}
		} else {
			$('body').removeClass('maxpos-edit-mode');
			$('#maxpos-edit-toggle-btn').removeClass('active').html('<kbd>F4</kbd><span>✏️ Editar (↑↓)</span>');
			$('#maxpos-edit-banner').removeClass('open');
			window.maxposEditedLineId = 0;
			var $last = $('.posinvoiceline').last();
			if ($last.length && $last.attr('id')) {
				$('.posinvoiceline').removeClass('selected');
				$last.addClass('selected');
				selectedline = $last.attr('id');
				selectedtext = $last.find('td:first').html();
			}
			if (typeof setFocusOnSearchField === 'function') setFocusOnSearchField();
		}
		MaxPosUpdateRegisterPanel();
	};

	window.MaxPosDeleteSelectedLine = function() {
		var target = MaxPosGetTargetLine();
		if (!target) {
			MaxPosShowToast('No hay líneas para eliminar.');
			return;
		}
		selectedline = target.id;
		if (typeof deleteline === 'function') {
			deleteline();
		}
		window.maxposEditedLineId = 0;
	};

	// Regla solicitada:
	// - Modo normal (Editar OFF): SIEMPRE toma el ÚLTIMO producto del ticket.
	// - Modo Edición (Editar ON): toma el producto que el usuario seleccionó en el ticket.
	function MaxPosGetTargetLine() {
		var $lines = $('.posinvoiceline');
		if (!$lines.length) {
			return null;
		}
		var $target = null;
		if (window.maxposEditMode) {
			if (window.maxposEditedLineId && $('#' + window.maxposEditedLineId).length) {
				$target = $('#' + window.maxposEditedLineId);
			} else if (typeof selectedline !== 'undefined' && selectedline && $('#' + selectedline).length) {
				$target = $('#' + selectedline);
			}
		}
		if (!$target || !$target.length) {
			$target = $lines.last();
		}
		var lineId = $target.attr('id');
		if (!lineId) return null;
		$('.posinvoiceline').removeClass('selected');
		$target.addClass('selected');
		selectedline = lineId;
		if (window.maxposEditMode) {
			window.maxposEditedLineId = lineId;
		}
		var label = $target.find('td:first').text().replace(/\s+/g, ' ').trim();
		return {
			id: lineId,
			label: label || ('Línea #' + lineId),
			isEditMode: !!window.maxposEditMode,
			isKg: parseInt($target.attr('data-is-kg'), 10) === 1,
			unitTtc: parseFloat($target.attr('data-unit-ttc')) || 0,
			qty: parseFloat($target.attr('data-qty')) || 1
		};
	}

	window.MaxPosCloseModals = function() {
		$('.maxpos-overlay').removeClass('open');
		$('#maxpos-weight-error, #maxpos-scale-error, #maxpos-price-error, #maxpos-checkout-error').hide().text('');
		if (!window.maxposEditMode && typeof setFocusOnSearchField === 'function') {
			setFocusOnSearchField();
		}
	};

	/* ===== F12: Buscar Producto (muestra Lista 1 Detal y Lista 2 Mayorista) ===== */
	function MaxPosRenderSearchRows() {
		var $tbody = $('#maxpos-search-tbody');
		$tbody.empty();
		if (!maxposResults.length) {
			$tbody.append('<tr><td colspan="5" style="text-align:center;color:#666;padding:16px;">No se encontraron productos.</td></tr>');
			return;
		}
		var isMay = (window.maxposActivePriceLevel === 2);
		for (var i = 0; i < maxposResults.length; i++) {
			var item = maxposResults[i];
			var $tr = $('<tr data-idx="' + i + '"></tr>');
			if (i === maxposActiveIdx) $tr.addClass('active');
			$tr.html(
				'<td><b>' + MaxPosEscapeHtml(item.ref || '') + '</b></td>' +
				'<td>' + MaxPosEscapeHtml(item.label || '') + (item.is_kg ? ' <small style="color:#b45309;font-weight:700;">(kg)</small>' : '') + '</td>' +
				'<td style="font-family:monospace;font-size:12px;">' + MaxPosEscapeHtml(item.barcode || '') + '</td>' +
				'<td class="' + (!isMay ? 'maxpos-col-active-detal' : '') + '" style="text-align:right;font-weight:700;">' + MaxPosFormatCOP(item.detal_ttc) + '</td>' +
				'<td class="' + (isMay ? 'maxpos-col-active' : '') + '" style="text-align:right;font-weight:700;">' + MaxPosFormatCOP(item.mayorista_ttc) + '</td>'
			);
			$tr.on('click', function() {
				var idx = parseInt($(this).attr('data-idx'), 10);
				if (maxposResults[idx]) {
					MaxPosAddProductToTicket(maxposResults[idx]);
				}
			});
			$tbody.append($tr);
		}
	}

	function MaxPosRunSearch(term) {
		var raw = (term || '').trim();
		var query = raw;
		var mMul = raw.match(/^(\d+(?:[.,]\d+)?)\s*[*xX]\s*(.*)$/);
		if (mMul) {
			query = mMul[2].trim();
		}
		$.getJSON('<?php echo DOL_URL_ROOT; ?>/custom/maxpos/api.php', {
			action: 'pos_search_both',
			token: '<?php echo currentToken(); ?>',
			q: query
		}, function(res) {
			maxposResults = (res && res.ok && Array.isArray(res.items)) ? res.items : [];
			maxposActiveIdx = 0;
			MaxPosRenderSearchRows();
		});
	}

	function MaxPosAddProductToTicket(item) {
		// Always pass invoiceid=0 so invoice.php strictly binds to (PROV-POS1-{place}) of the active floating caja / browser tab
		var activePlace = String(place || '0');
		var qty = (item && item.qty) ? parseFloat(item.qty) : 1;
		if (isNaN(qty) || qty <= 0) qty = 1;
		var hasExplicitQty = (item && item.qty !== undefined && item.qty !== null && Math.abs(qty - 1) > 0.0001) || !!(item && item.from_scale_barcode);
		var hintIsKg = !!(item && (item.is_kg === 1 || item.is_kg === true || item.is_kg === '1'));
		MaxPosToggleEditMode(false);
		MaxPosCloseModals();
		$('#poslines').load('invoice.php?action=addline&token=<?php echo currentToken(); ?>&place=' + encodeURIComponent(activePlace) + '&idproduct=' + encodeURIComponent(item.rowid) + '&selectedline=0&qty=' + encodeURIComponent(qty) + '&invoiceid=0', function() {
			if (typeof ClearSearch === 'function') {
				ClearSearch(false);
			}
			MaxPosRefreshHoldBadge();
			MaxPosUpdateRegisterPanel();

			// PESO AUTOMÁTICO para productos pesables (kg: papa, cebolla, carnes, queso, granos sueltos...)
			var addedLine = MaxPosGetTargetLine();
			var isWeighable = hintIsKg || !!(addedLine && addedLine.isKg);
			if (isWeighable && !hasExplicitQty && addedLine) {
				var freshScaleWeight = (maxposScalePort && maxposScaleLastWeight > 0 && (Date.now() - maxposScaleLastTs) <= 3000) ? maxposScaleLastWeight : 0;
				if (freshScaleWeight > 0) {
					maxposWeightTargetLine = addedLine;
					window.MaxPosApplyExactQty(freshScaleWeight);
					MaxPosShowToast('Peso automático báscula: ' + addedLine.label + ' — ' + freshScaleWeight.toFixed(3) + ' kg');
				} else if (maxposScalePort) {
					window.MaxPosOpenScale();
				} else {
					window.MaxPosOpenWeight(true);
				}
			}
		});
	}

	window.MaxPosOpenSearch = function() {
		MaxPosCloseModals();
		$('#MaxPosSearchModal').addClass('open');
		var $inp = $('#maxpos-search-input');
		$inp.val($('#search').val() || '').focus().select();
		MaxPosRunSearch($inp.val());
	};

	/* ===== F5: Peso en Gramos (2000 = 2 kg) y Cantidad Manual ===== */
	function MaxPosParseF5Quantity(rawStr, mode) {
		var s = String(rawStr || '').trim().toLowerCase();
		if (!s) return { valid: false, qty: 0, text: '' };
		var hasKgSuffix = /(kg|k)$/.test(s);
		var hasGramSuffix = !hasKgSuffix && /(gr|g)$/.test(s);
		var numStr = s.replace(/[^0-9.,]/g, '');
		if (!numStr) return { valid: false, qty: 0, text: '' };

		var hasDecimal = /[.,]/.test(numStr);
		var val = parseFloat(numStr.replace(',', '.'));
		if (isNaN(val) || val <= 0) return { valid: false, qty: 0, text: '' };

		// Explicit suffix always wins
		if (hasKgSuffix) {
			return { valid: true, qty: Math.round(val * 1000) / 1000, isGrams: false, text: val.toFixed(3) + ' kg' };
		}
		if (hasGramSuffix) {
			var kgExp = Math.round((val / 1000.0) * 1000) / 1000;
			return { valid: true, qty: kgExp, isGrams: true, grams: val, text: Math.round(val).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ' g  ➜  ' + kgExp.toFixed(3) + ' kg' };
		}

		if (mode === 'grams') {
			// In Gramos mode: integers (e.g. 2000, 500, 250, 1250) convert g -> kg!
			// If user explicitly types a small decimal like 1.5 or 0.75 (< 50), keep it as kg directly.
			if (hasDecimal && val < 50) {
				var kgDir = Math.round(val * 1000) / 1000;
				return { valid: true, qty: kgDir, isGrams: false, text: kgDir.toFixed(3) + ' kg' };
			}
			var kg = Math.round((val / 1000.0) * 1000) / 1000;
			return { valid: true, qty: kg, isGrams: true, grams: val, text: Math.round(val).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ' g  ➜  ' + kg.toFixed(3) + ' kg' };
		}

		// Units / direct mode
		return { valid: true, qty: Math.round(val * 1000) / 1000, isGrams: false, text: val + ' und' };
	}

	window.MaxPosSetWeightMode = function(mode) {
		maxposWeightMode = (mode === 'units') ? 'units' : 'grams';
		var isG = (maxposWeightMode === 'grams');
		$('#maxpos-wm-grams').toggleClass('active-g', isG);
		$('#maxpos-wm-units').toggleClass('active-u', !isG);
		$('#maxpos-quick-grams-wrap').toggle(isG);
		$('#maxpos-quick-units-wrap').toggle(!isG);
		$('#maxpos-weight-input').attr('placeholder', isG ? 'Peso en gramos: ej. 2000 (= 2 kg), 500 (= 0.5 kg)...' : 'Cantidad en unidades: ej. 2, 5, 12...');
		MaxPosUpdateWeightPreview();
		$('#maxpos-weight-input').focus();
	};

	window.MaxPosUpdateWeightPreview = function() {
		var $prev = $('#maxpos-weight-preview');
		var isG = (maxposWeightMode === 'grams');
		$prev.toggleClass('unit-mode', !isG);
		var raw = ($('#maxpos-weight-input').val() || '').trim();
		if (!raw) {
			$prev.text(isG ? '⚖️ Escribe gramos: 2000 ➜ 2.000 kg · 500 ➜ 0.500 kg' : '📦 Escribe la cantidad de unidades (ej: 5)');
			return;
		}
		var parsed = MaxPosParseF5Quantity(raw, maxposWeightMode);
		if (!parsed.valid) {
			$prev.text('⚠️ Valor no válido');
			return;
		}
		var unitP = (maxposWeightTargetLine && maxposWeightTargetLine.unitTtc > 0) ? maxposWeightTargetLine.unitTtc : 0;
		var subTxt = unitP > 0 ? ('  ·  Total: ' + MaxPosFormatCOP(parsed.qty * unitP)) : '';
		$prev.text((isG || parsed.isGrams ? '⚖️ ' : '📦 ') + parsed.text + subTxt);
	};

	window.MaxPosOpenWeight = function(autoOpened) {
		MaxPosCloseModals();
		maxposWeightAutoOpened = !!autoOpened;
		var line = MaxPosGetTargetLine();
		maxposWeightTargetLine = line;
		$('#MaxPosWeightModal').addClass('open');
		var $badge = $('#maxpos-weight-prod').removeClass('editing');
		if (!line) {
			$badge.text('No hay productos en el ticket actual.');
			$('#maxpos-weight-error').text('Primero agrega un producto al ticket (usa F12 para buscar).').show();
			$('#maxpos-weight-input').val('').prop('disabled', true);
			return;
		}
		var unitHint = line.unitTtc > 0 ? (' — ' + MaxPosFormatCOP(line.unitTtc) + (line.isKg ? ' / kg' : ' / und')) : '';
		if (line.isEditMode) {
			$badge.addClass('editing').text('EDITANDO: ' + line.label + unitHint);
		} else if (maxposWeightAutoOpened && line.isKg) {
			$badge.text('PESO AUTOMÁTICO (kg): ' + line.label + unitHint);
		} else {
			$badge.text('Último producto: ' + line.label + unitHint);
		}
		$('#maxpos-weight-error').hide();
		$('#maxpos-weight-input').prop('disabled', false).val('');
		// Auto-select Gramos mode for weighed (kg) items, Units mode for regular items
		MaxPosSetWeightMode(line.isKg ? 'grams' : 'units');
		setTimeout(function() { $('#maxpos-weight-input').focus(); }, 30);
	};

	window.MaxPosApplyExactQty = function(qtyNum) {
		var line = maxposWeightTargetLine || MaxPosGetTargetLine();
		if (!line) return;
		var num = parseFloat(qtyNum);
		if (isNaN(num) || num <= 0) return;
		MaxPosCloseModals();
		$('#poslines').load('invoice.php?action=updateqty&token=<?php echo currentToken(); ?>&place=' + encodeURIComponent(place) + '&idline=' + encodeURIComponent(line.id) + '&number=' + encodeURIComponent(num), function() {
			editnumber = '';
			MaxPosBeep(true);
			MaxPosUpdateRegisterPanel();
			if (!window.maxposEditMode && typeof setFocusOnSearchField === 'function') setFocusOnSearchField();
		});
	};

	window.MaxPosApplyWeightValue = function(val) {
		window.MaxPosApplyExactQty(parseFloat(val));
	};

	window.MaxPosSubmitWeight = function() {
		var line = maxposWeightTargetLine || MaxPosGetTargetLine();
		if (!line) return;
		var rawInput = ($('#maxpos-weight-input').val() || '').trim();
		// Doble Enter sin escribir nada en Modo Edición cierra y sale de Modo Edición; en peso automático deja 1.000 kg exacto
		if (rawInput === '' && window.maxposEditMode) {
			MaxPosCloseModals();
			MaxPosToggleEditMode(false);
			return;
		}
		if (rawInput === '' && maxposWeightAutoOpened) {
			maxposWeightAutoOpened = false;
			MaxPosCloseModals();
			return;
		}
		var parsed = MaxPosParseF5Quantity(rawInput, maxposWeightMode);
		if (!parsed.valid || parsed.qty <= 0) {
			$('#maxpos-weight-error').text(maxposWeightMode === 'grams' ? 'Ingresa un peso válido en gramos (ej: 2000 para 2 kg, 500 para 0.5 kg).' : 'Ingresa una cantidad válida mayor que 0 (ej: 5).').show();
			$('#maxpos-weight-input').focus().select();
			return;
		}
		window.MaxPosApplyExactQty(parsed.qty);
	};

	/* ===== F8: Peso Electrónico (Báscula Serial COM/USB + HID) ===== */
	function MaxPosSetScaleStatus(text, cls) {
		var $s = $('#maxpos-scale-status');
		$s.removeClass('ok err').text(text);
		if (cls) $s.addClass(cls);
	}

	function MaxPosUpdateScaleLcd(val, fromLiveScale) {
		if (!isNaN(val) && val > 0) {
			maxposScaleLastWeight = val;
			if (fromLiveScale) maxposScaleLastTs = Date.now();
			$('#maxpos-scale-lcd').text(val.toFixed(3) + ' kg');
		} else {
			if (fromLiveScale) {
				maxposScaleLastWeight = 0;
				maxposScaleLastTs = 0;
			}
			$('#maxpos-scale-lcd').text('0.000 kg');
		}
	}

	async function MaxPosStartSerialLoop(port) {
		if (maxposScaleReading) return;
		maxposScaleReading = true;
		try {
			var decoder = new TextDecoderStream();
			port.readable.pipeTo(decoder.writable).catch(function() {});
			maxposScaleReader = decoder.readable.getReader();
			while (maxposScaleReading) {
				var res = await maxposScaleReader.read();
				if (res.done) break;
				if (res.value) {
					maxposScaleBuffer += res.value;
					var lines = maxposScaleBuffer.split(/[\r\n]+/);
					maxposScaleBuffer = lines.pop() || '';
					for (var i = 0; i < lines.length; i++) {
						var w = MaxPosParseScaleWeight(lines[i]);
						if (!isNaN(w) && w >= 0) {
							MaxPosUpdateScaleLcd(w, true);
							if (w > 0) {
								if ($('#MaxPosScaleModal').hasClass('open')) {
									$('#maxpos-scale-input').val(w.toFixed(3));
									MaxPosSetScaleStatus('Peso estable recibido de báscula', 'ok');
								} else if ($('#MaxPosWeightModal').hasClass('open') && maxposWeightMode === 'grams') {
									$('#maxpos-weight-input').val(w.toFixed(3));
									MaxPosUpdateWeightPreview();
								}
							}
						}
					}
				}
			}
		} catch (err) {
			if (maxposScalePort === port) {
				maxposScalePort = null;
				maxposScaleLastWeight = 0;
				maxposScaleLastTs = 0;
			}
			MaxPosSetScaleStatus('Lectura detenida: ' + (err && err.message ? err.message : err), 'err');
		} finally {
			maxposScaleReading = false;
		}
	}

	window.MaxPosConnectScale = async function() {
		if (!('serial' in navigator)) {
			MaxPosSetScaleStatus('Tu navegador no soporta puerto serial COM (usa Chrome o Edge, o báscula USB teclado).', 'err');
			return;
		}
		try {
			var baud = parseInt($('#maxpos-scale-baud').val(), 10) || 9600;
			localStorage.setItem('maxpos_scale_baud', String(baud));
			if (maxposScalePort) {
				try {
					maxposScaleReading = false;
					if (maxposScaleReader) await maxposScaleReader.cancel();
					await maxposScalePort.close();
				} catch (e) {}
				maxposScalePort = null;
			}
			var port = await navigator.serial.requestPort();
			await port.open({ baudRate: baud, dataBits: 8, stopBits: 1, parity: 'none' });
			maxposScalePort = port;
			MaxPosSetScaleStatus('Báscula conectada (' + baud + ' bps)', 'ok');
			MaxPosStartSerialLoop(port);
			window.MaxPosRequestScaleReading();
		} catch (err) {
			if (err && err.name === 'NotFoundError') {
				MaxPosSetScaleStatus('Selección de puerto cancelada.', '');
			} else {
				MaxPosSetScaleStatus('No se pudo abrir la báscula: ' + (err && err.message ? err.message : err), 'err');
			}
		}
	};

	window.MaxPosRequestScaleReading = async function() {
		if (!maxposScalePort && ('serial' in navigator)) {
			try {
				var ports = await navigator.serial.getPorts();
				if (ports && ports.length > 0) {
					var baud = parseInt(localStorage.getItem('maxpos_scale_baud') || $('#maxpos-scale-baud').val(), 10) || 9600;
					var candidatePort = ports[0];
					if (!candidatePort.readable) {
						await candidatePort.open({ baudRate: baud, dataBits: 8, stopBits: 1, parity: 'none' });
					}
					maxposScalePort = candidatePort;
					MaxPosSetScaleStatus('Báscula reconectada (' + baud + ' bps)', 'ok');
					MaxPosStartSerialLoop(maxposScalePort);
				}
			} catch (e) {}
		}
		if (maxposScalePort && maxposScalePort.writable) {
			try {
				var writer = maxposScalePort.writable.getWriter();
				var enc = new TextEncoder();
				await writer.write(enc.encode('W\r\nP\r\n'));
				writer.releaseLock();
				MaxPosSetScaleStatus('Solicitando peso a la báscula...', 'ok');
			} catch (e) {}
		} else {
			MaxPosSetScaleStatus('Conecta tu báscula (COM/USB) o envía el peso directo por teclado USB.', '');
		}
	};

	window.MaxPosOpenScale = function() {
		MaxPosCloseModals();
		var line = MaxPosGetTargetLine();
		$('#MaxPosScaleModal').addClass('open');
		var savedBaud = localStorage.getItem('maxpos_scale_baud');
		if (savedBaud) $('#maxpos-scale-baud').val(savedBaud);
		var $badge = $('#maxpos-scale-prod').removeClass('editing');
		if (!line) {
			$badge.text('No hay productos en el ticket actual.');
			$('#maxpos-scale-error').text('Primero agrega un producto al ticket (usa F12 para buscar).').show();
			$('#maxpos-scale-input').val('').prop('disabled', true);
			return;
		}
		if (line.isEditMode) {
			$badge.addClass('editing').text('✏️ EDITANDO: ' + line.label);
		} else {
			$badge.text('Último producto: ' + line.label);
		}
		$('#maxpos-scale-error').hide();
		$('#maxpos-scale-input').prop('disabled', false).val(maxposScaleLastWeight > 0 ? maxposScaleLastWeight.toFixed(3) : '').focus().select();
		MaxPosUpdateScaleLcd(maxposScaleLastWeight);
		window.MaxPosRequestScaleReading();
	};

	window.MaxPosSubmitScale = function() {
		var line = MaxPosGetTargetLine();
		if (!line) return;
		var val = MaxPosParseScaleWeight($('#maxpos-scale-input').val());
		if (isNaN(val) || val <= 0) {
			$('#maxpos-scale-error').text('No hay peso válido leído. Conecta la báscula o verifica que el peso sea mayor que 0.').show();
			$('#maxpos-scale-input').focus().select();
			return;
		}
		MaxPosCloseModals();
		$('#poslines').load('invoice.php?action=updateqty&token=<?php echo currentToken(); ?>&place=' + encodeURIComponent(place) + '&idline=' + encodeURIComponent(line.id) + '&number=' + encodeURIComponent(val), function() {
			editnumber = '';
			MaxPosBeep(true);
			MaxPosUpdateRegisterPanel();
			if (!window.maxposEditMode && typeof setFocusOnSearchField === 'function') setFocusOnSearchField();
		});
	};

	/* ===== F7: Cambiar Precio Unitario / Total Línea (Libre: mayor o menor) ===== */
	var maxposPriceMode = 'unit';
	var maxposPriceTargetLine = null;

	window.MaxPosSetPriceMode = function(mode) {
		maxposPriceMode = (mode === 'total') ? 'total' : 'unit';
		$('#maxpos-pmode-unit').toggleClass('active', maxposPriceMode === 'unit');
		$('#maxpos-pmode-total').toggleClass('active', maxposPriceMode === 'total');
		$('#maxpos-price-input').attr('placeholder', maxposPriceMode === 'total' ? 'Valor total a cobrar por esta línea (ej: 5000)' : 'Nuevo precio unitario en COP (ej: 4000)').focus().select();
		window.MaxPosUpdatePricePreview();
	};

	window.MaxPosUpdatePricePreview = function() {
		var line = maxposPriceTargetLine || MaxPosGetTargetLine();
		var $prev = $('#maxpos-price-preview');
		if (!line) { $prev.text(''); return; }
		var num = MaxPosParseCOP($('#maxpos-price-input').val());
		var qty = line.qty > 0 ? line.qty : 1;
		if (isNaN(num) || num < 0) {
			$prev.text('Actual: ' + MaxPosFormatCOP(line.unitTtc) + ' × ' + qty + ' = ' + MaxPosFormatCOP(Math.round(line.unitTtc * qty)));
			return;
		}
		if (maxposPriceMode === 'total') {
			var unitCalc = num / qty;
			$prev.text('Total línea: ' + MaxPosFormatCOP(num) + '  (Unitario: ' + MaxPosFormatCOP(Math.round(unitCalc)) + ' × ' + qty + ')');
		} else {
			$prev.text('Nuevo unitario: ' + MaxPosFormatCOP(num) + '  × ' + qty + ' = ' + MaxPosFormatCOP(Math.round(num * qty)));
		}
	};

	window.MaxPosOpenPrice = function() {
		MaxPosCloseModals();
		var line = MaxPosGetTargetLine();
		maxposPriceTargetLine = line;
		maxposPriceMode = 'unit';
		$('#maxpos-pmode-unit').addClass('active');
		$('#maxpos-pmode-total').removeClass('active');
		$('#maxpos-price-save-cat').prop('checked', false);
		$('#MaxPosPriceModal').addClass('open');
		var $badge = $('#maxpos-price-prod').removeClass('editing');
		if (!line) {
			$badge.text('No hay productos en el ticket actual.');
			$('#maxpos-price-error').text('Primero agrega un producto al ticket (usa F12 para buscar).').show();
			$('#maxpos-price-input').val('').prop('disabled', true);
			$('#maxpos-price-preview').text('');
			return;
		}
		var curTxt = line.unitTtc > 0 ? (' — Actual: ' + MaxPosFormatCOP(line.unitTtc)) : '';
		if (line.isEditMode) {
			$badge.addClass('editing').text('EDITANDO: ' + line.label + curTxt);
		} else {
			$badge.text('Último producto: ' + line.label + curTxt);
		}
		$('#maxpos-price-error').hide();
		$('#maxpos-price-input').prop('disabled', false).val('').focus();
		window.MaxPosUpdatePricePreview();
	};

	window.MaxPosSubmitPrice = function() {
		var line = maxposPriceTargetLine || MaxPosGetTargetLine();
		if (!line) return;
		var num = MaxPosParseCOP($('#maxpos-price-input').val());
		if (isNaN(num) || num < 0) {
			$('#maxpos-price-error').text('Ingresa un precio válido (ej: 4000).').show();
			$('#maxpos-price-input').focus().select();
			return;
		}
		var qty = line.qty > 0 ? line.qty : 1;
		var unitPrice = (maxposPriceMode === 'total') ? (Math.round((num / qty) * 10000) / 10000) : num;
		var saveCat = $('#maxpos-price-save-cat').is(':checked') ? 1 : 0;
		MaxPosCloseModals();
		$('#poslines').load('invoice.php?action=updateprice&token=<?php echo currentToken(); ?>&place=' + encodeURIComponent(place) + '&idline=' + encodeURIComponent(line.id) + '&number=' + encodeURIComponent(unitPrice) + '&savecatalog=' + saveCat, function() {
			editnumber = '';
			MaxPosBeep(true);
			MaxPosUpdateRegisterPanel();
			if (saveCat) {
				MaxPosShowToast('Precio actualizado en ticket y guardado en el catálogo.');
			}
			if (!window.maxposEditMode && typeof ClearSearch === 'function') ClearSearch(false);
		});
	};

	/* ===== Cobrar / Facturar en Caja (Intro / Av Pág) + Pago Mixto + Vista Previa ===== */
	window.MaxPosRecalcMixed = function(changedField) {
		if (!maxposCheckoutInvoice) return;
		var total = Math.round(parseFloat(maxposCheckoutInvoice.total_ttc) || 0);
		var cash = MaxPosParseCOP($('#maxpos-mix-cash').val());
		var other = MaxPosParseCOP($('#maxpos-mix-other').val());
		if (changedField === 'cash' && !isNaN(cash) && cash >= 0) {
			var rem = Math.max(0, total - cash);
			$('#maxpos-mix-other').val(rem > 0 ? rem : 0);
			other = rem;
		} else if (changedField === 'other' && !isNaN(other) && other >= 0) {
			var remC = Math.max(0, total - other);
			$('#maxpos-mix-cash').val(remC > 0 ? remC : 0);
			cash = remC;
		}
		var sum = (isNaN(cash) ? 0 : cash) + (isNaN(other) ? 0 : other);
		var diff = sum - total;
		var $box = $('#maxpos-checkout-change-box').removeClass('due');
		if (diff >= -0.01) {
			$('#maxpos-checkout-change-label').text('Vuelto (Efectivo)');
			$('#maxpos-checkout-change').text(MaxPosFormatCOP(Math.max(0, diff)));
		} else {
			$box.addClass('due');
			$('#maxpos-checkout-change-label').text('Falta en Pago Mixto');
			$('#maxpos-checkout-change').text(MaxPosFormatCOP(Math.abs(diff)));
		}
	};

	window.MaxPosSelectPayMethod = function(code) {
		maxposPayMethod = code;
		$('.maxpos-method-btn').removeClass('active');
		$('.maxpos-method-btn[data-pay="' + code + '"]').addClass('active');
		if (code === 'MIXED') {
			$('#maxpos-mixed-box').addClass('open');
			$('#maxpos-single-pay-wrap').hide();
			if (maxposCheckoutInvoice) {
				var half = Math.round((parseFloat(maxposCheckoutInvoice.total_ttc) || 0) / 2);
				$('#maxpos-mix-cash').val(half);
				MaxPosRecalcMixed('cash');
			}
			setTimeout(function() { $('#maxpos-mix-cash').focus().select(); }, 30);
			return;
		}
		$('#maxpos-mixed-box').removeClass('open');
		if (code === 'delayed') {
			$('#maxpos-credit-box').addClass('open');
			$('#maxpos-single-pay-wrap').hide();
			$('#maxpos-pay-received').val('0').prop('disabled', true);
			$('#maxpos-checkout-confirm-btn').text('Guardar Factura a Crédito (Intro)');
			MaxPosLoadCreditCustomers();
		} else {
			$('#maxpos-credit-box').removeClass('open');
			$('#maxpos-single-pay-wrap').show();
			$('#maxpos-pay-received').prop('disabled', false);
			$('#maxpos-checkout-confirm-btn').text('Facturar y Ver Ticket (Intro)');
			if (code !== 'LIQ' && maxposCheckoutInvoice) {
				$('#maxpos-pay-received').val(Math.round(maxposCheckoutInvoice.total_ttc));
			}
		}
		MaxPosRecalcChange();
		if (code !== 'delayed') {
			$('#maxpos-pay-received').focus().select();
		} else {
			setTimeout(function() {
				if ($('#maxpos-credit-sel').val() === '0') {
					$('#maxpos-credit-new-name').focus();
				}
			}, 40);
		}
	};

	var maxposCreditSaleMode = false;
	var maxposCreditCustomersCache = [];

	window.MaxPosLoadCreditCustomers = function(callback) {
		$.getJSON('<?php echo DOL_URL_ROOT; ?>/custom/maxpos/api.php', {
			action: 'pos_customers',
			token: '<?php echo currentToken(); ?>'
		}, function(res) {
			if (!res || !res.ok) return;
			maxposCreditCustomersCache = res.items || [];
			var opts = '<option value="0">— Elegir cliente fiado —</option>';
			for (var i = 0; i < maxposCreditCustomersCache.length; i++) {
				var c = maxposCreditCustomersCache[i];
				var debtTxt = (c.debt > 0) ? (' (Debe ' + MaxPosFormatCOP(c.debt) + ')') : '';
				opts += '<option value="' + c.id + '">' + MaxPosEscapeHtml(c.name) + debtTxt + '</option>';
			}
			var prevPanel = $('#maxpos-panel-cred-sel').val() || '0';
			var prevModal = $('#maxpos-credit-sel').val() || '0';
			$('#maxpos-panel-cred-sel').html(opts);
			$('#maxpos-credit-sel').html(opts);
			if (prevPanel !== '0') $('#maxpos-panel-cred-sel').val(prevPanel);
			if (prevModal !== '0') $('#maxpos-credit-sel').val(prevModal);
			if (typeof callback === 'function') callback();
		});
	};

	window.MaxPosOnPanelCreditSelect = function() {
		var v = $('#maxpos-panel-cred-sel').val() || '0';
		if (v !== '0') {
			$('#maxpos-panel-cred-new').val('');
		}
	};

	window.MaxPosToggleCreditSale = function(checked) {
		maxposCreditSaleMode = !!checked;
		$('#maxpos-credit-chk').prop('checked', maxposCreditSaleMode);
		$('#maxpos-credit-toggle').toggleClass('active', maxposCreditSaleMode);
		$('#maxpos-panel-credit-cust').toggleClass('open', maxposCreditSaleMode);
		if (maxposCreditSaleMode) {
			$('#maxpos-big-pay-main').text('FACTURAR A CRÉDITO / FIADO');
			$('#maxpos-big-pay-sub').text('Se guarda en Cartera (Intro o Av Pág)');
			MaxPosLoadCreditCustomers();
		} else {
			$('#maxpos-big-pay-main').text('COBRAR Y FACTURAR');
			$('#maxpos-big-pay-sub').text('Intro (Enter) o Av Pág');
			$('#maxpos-panel-cred-sel').val('0');
			$('#maxpos-panel-cred-new').val('');
		}
	};

	window.MaxPosSetCashAmount = function(val) {
		if (!maxposCheckoutInvoice) return;
		if (val === 'exact') {
			$('#maxpos-pay-received').val(Math.round(maxposCheckoutInvoice.total_ttc));
		} else if (val === 'clear') {
			$('#maxpos-pay-received').val('');
		} else {
			$('#maxpos-pay-received').val(val);
		}
		MaxPosRecalcChange();
		$('#maxpos-pay-received').focus();
	};

	function MaxPosRecalcChange() {
		if (!maxposCheckoutInvoice) return;
		var total = parseFloat(maxposCheckoutInvoice.total_ttc) || 0;
		var raw = ($('#maxpos-pay-received').val() || '').trim();
		var $box = $('#maxpos-checkout-change-box').removeClass('due');
		var $lbl = $('#maxpos-checkout-change-label');
		var $val = $('#maxpos-checkout-change');

		if (maxposPayMethod === 'delayed') {
			$box.addClass('due');
			$lbl.text('Saldo a Cartera (Fiado)');
			$val.text(MaxPosFormatCOP(total));
			return;
		}
		if (raw === '') {
			$lbl.text('Vuelto (Pago exacto)');
			$val.text('$ 0');
			return;
		}
		var received = MaxPosParseCOP(raw);
		if (isNaN(received) || received < 0) {
			$box.addClass('due');
			$lbl.text('Valor inválido');
			$val.text('—');
			return;
		}
		var diff = received - total;
		if (diff >= -0.01) {
			$lbl.text('Vuelto / Cambio');
			$val.text(MaxPosFormatCOP(Math.max(0, diff)));
		} else {
			$box.addClass('due');
			$lbl.text('Falta por pagar');
			$val.text(MaxPosFormatCOP(Math.abs(diff)));
		}
	}

	window.MaxPosOpenClassicPay = function() {
		MaxPosCloseModals();
		if (typeof maxposClassicCloseBill === 'function') {
			maxposClassicCloseBill();
		}
	};

	window.MaxPosHandlePayOrPrint = function() {
		var curId = parseInt($('#invoiceid').val(), 10) || (typeof placeid !== 'undefined' ? parseInt(placeid, 10) : 0) || 0;
		if (!curId) {
			if (maxposLastReceiptId > 0) {
				window.MaxPosOpenReceiptPreview(maxposLastReceiptId, 0);
			} else {
				MaxPosShowToast('Agrega al menos un producto al ticket antes de cobrar o imprimir.');
			}
			return;
		}
		$.getJSON('<?php echo DOL_URL_ROOT; ?>/takepos/ajax/ajax.php?action=getInvoice&token=<?php echo currentToken(); ?>&id=' + curId, function(inv) {
			if (!inv || !inv.id) {
				MaxPosShowToast('No se encontró una venta activa para cobrar.');
				return;
			}
			if (parseInt(inv.paye, 10) === 1) {
				window.MaxPosOpenReceiptPreview(inv.id, 0);
				return;
			}
			if (!inv.lines || !inv.lines.length) {
				MaxPosShowToast('El ticket no tiene productos. Agrega productos con F12 o lector de barras.');
				return;
			}
			window.MaxPosOpenCheckout(inv);
		});
	};

	window.MaxPosOpenCheckout = function(invData) {
		if (!invData) {
			window.MaxPosHandlePayOrPrint();
			return;
		}
		MaxPosCloseModals();
		maxposCheckoutInvoice = invData;
		maxposPayMethod = 'LIQ';
		maxposPayBusy = false;

		var customerName = ($('#customer').text() || 'Consumidor Final').replace(/\s+/g, ' ').trim();
		var itemCount = invData.lines ? invData.lines.length : $('.posinvoiceline').length;
		$('#maxpos-checkout-meta').html(
			'<b>Cliente:</b> ' + MaxPosEscapeHtml(customerName) +
			' &nbsp;|&nbsp; <b>Líneas:</b> ' + itemCount +
			' &nbsp;|&nbsp; <b>Subtotal:</b> ' + MaxPosFormatCOP(invData.total_ht) +
			' &nbsp;|&nbsp; <b>IVA:</b> ' + MaxPosFormatCOP(invData.total_tva)
		);
		$('#maxpos-checkout-total').text(MaxPosFormatCOP(invData.total_ttc));
		$('.maxpos-method-btn').removeClass('active');
		$('#maxpos-mixed-box').removeClass('open');
		$('#maxpos-credit-box').removeClass('open');
		$('#maxpos-pay-received').prop('disabled', false).val('');
		$('#maxpos-pay-date').val('<?php echo date('Y-m-d'); ?>');
		$('#maxpos-checkout-error').hide().text('');

		// Pre-sync any customer selected/typed in the main Caja Credit checkbox
		var panelSel = $('#maxpos-panel-cred-sel').val() || '0';
		var panelNew = ($('#maxpos-panel-cred-new').val() || '').trim();
		$('#maxpos-credit-new-name').val(panelNew);
		$('#maxpos-credit-new-phone').val('');

		var curSocIdOpen = parseInt(invData.socid, 10) || 0;
		var defaultSocIdOpen = <?php echo (int) getDolGlobalInt('CASHDESK_ID_THIRDPARTY1', 2); ?>;
		var mayorSocIdOpen = <?php echo (int) getDolGlobalInt('MAXPOS_WHOLESALE_SOCID', 0); ?>;
		var isGenericSoc = (curSocIdOpen <= 1 || curSocIdOpen === defaultSocIdOpen || (mayorSocIdOpen > 0 && curSocIdOpen === mayorSocIdOpen) || /^consumidor final$|^cliente mayorista$/i.test(customerName));

		$('#MaxPosCheckoutModal').addClass('open');
		if (maxposCreditSaleMode) {
			MaxPosSelectPayMethod('delayed');
			MaxPosLoadCreditCustomers(function() {
				if (panelSel !== '0') {
					$('#maxpos-credit-sel').val(panelSel);
				} else if (!isGenericSoc && curSocIdOpen > 0) {
					$('#maxpos-credit-sel').val(String(curSocIdOpen));
				}
			});
		} else {
			$('.maxpos-method-btn[data-pay="LIQ"]').addClass('active');
			$('#maxpos-single-pay-wrap').show();
			$('#maxpos-checkout-confirm-btn').prop('disabled', false).text('Facturar y Ver Ticket (Intro)');
			MaxPosRecalcChange();
			setTimeout(function() {
				$('#maxpos-pay-received').focus();
			}, 40);
		}
	};

	window.MaxPosConfirmCheckout = function() {
		if (maxposPayBusy || !maxposCheckoutInvoice) return;
		var total = parseFloat(maxposCheckoutInvoice.total_ttc) || 0;
		var isCredit = (maxposPayMethod === 'delayed');
		var isMixed = (maxposPayMethod === 'MIXED');
		var billedPlace = String(place || '0');

		if (isMixed) {
			var mixCash = MaxPosParseCOP($('#maxpos-mix-cash').val());
			var mixOther = MaxPosParseCOP($('#maxpos-mix-other').val());
			var mixCode = $('#maxpos-mix-code').val() || 'VIR';
			if (isNaN(mixCash) || mixCash <= 0 || isNaN(mixOther) || mixOther <= 0) {
				$('#maxpos-checkout-error').text('En Pago Mixto ingresa un valor mayor a 0 en Efectivo y en el segundo medio.').show();
				return;
			}
			if (mixCash + mixOther + 0.5 < total) {
				$('#maxpos-checkout-error').text('La suma (' + MaxPosFormatCOP(mixCash + mixOther) + ') es menor al total (' + MaxPosFormatCOP(total) + ').').show();
				return;
			}
			maxposPayBusy = true;
			$('#maxpos-checkout-error').hide();
			$('#maxpos-checkout-confirm-btn').prop('disabled', true).text('Registrando pago mixto...');
			$.post('<?php echo DOL_URL_ROOT; ?>/custom/maxpos/api.php', {
				action: 'mixed_checkout',
				token: '<?php echo currentToken(); ?>',
				invoiceid: maxposCheckoutInvoice.id,
				cash_amount: mixCash,
				other_amount: mixOther,
				other_code: mixCode,
				date: ($('#maxpos-pay-date').val() || '<?php echo date('Y-m-d'); ?>')
			}, function(res) {
				maxposPayBusy = false;
				if (!res || !res.ok) {
					$('#maxpos-checkout-confirm-btn').prop('disabled', false).text('✅ Facturar y Ver Ticket (Intro)');
					$('#maxpos-checkout-error').text((res && res.error) ? res.error : 'Error registrando pago mixto.').show();
					return;
				}
				MaxPosToggleEditMode(false);
				maxposLastReceiptId = res.id;
				maxposLastReceiptPaid = false;
				MaxPosBeep(true);
				MaxPosResetActiveCajaNow(billedPlace);
				window.MaxPosOpenReceiptPreview(res.id, 0, {
					ref: res.ref,
					total: res.total,
					received: mixCash + mixOther,
					change: res.change || 0,
					method: 'Mixto (Efectivo + ' + res.other_label + ')',
					alreadyReset: true
				});
			}, 'json').fail(function() {
				maxposPayBusy = false;
				$('#maxpos-checkout-confirm-btn').prop('disabled', false).text('✅ Facturar y Ver Ticket (Intro)');
				$('#maxpos-checkout-error').text('Error de conexión al registrar pago mixto.').show();
			});
			return;
		}
		var raw = ($('#maxpos-pay-received').val() || '').trim();
		var received = isCredit ? 0 : ((raw === '') ? total : MaxPosParseCOP(raw));

		if (isCredit) {
			var curSocId = parseInt(maxposCheckoutInvoice.socid, 10) || 0;
			var defaultSocId = <?php echo (int) getDolGlobalInt('CASHDESK_ID_THIRDPARTY1', 2); ?>;
			var mayorSocId = <?php echo (int) getDolGlobalInt('MAXPOS_WHOLESALE_SOCID', 0); ?>;
			var chosenSocId = parseInt($('#maxpos-credit-sel').val(), 10) || parseInt($('#maxpos-panel-cred-sel').val(), 10) || 0;
			var newCustName = ($('#maxpos-credit-new-name').val() || $('#maxpos-panel-cred-new').val() || '').trim();
			var newCustPhone = ($('#maxpos-credit-new-phone').val() || '').trim();
			var curCustName = ($('#customer').text() || '').trim();
			var isGeneric = (curSocId <= 1 || curSocId === defaultSocId || (mayorSocId > 0 && curSocId === mayorSocId) || /^consumidor final$|^cliente mayorista$/i.test(curCustName));

			if (chosenSocId <= 0 && newCustName === '' && isGeneric) {
				$('#maxpos-checkout-error').text('Elige un cliente de la lista o escribe su nombre arriba para guardar la factura a Crédito / Fiado.').show();
				$('#maxpos-credit-new-name').focus();
				return;
			}
			if (chosenSocId > 0 || newCustName !== '') {
				maxposPayBusy = true;
				$('#maxpos-checkout-error').hide();
				$('#maxpos-checkout-confirm-btn').prop('disabled', true).text('Asignando cliente y guardando crédito...');
				$.post('<?php echo DOL_URL_ROOT; ?>/custom/maxpos/api.php', {
					action: 'pos_set_credit_customer',
					token: '<?php echo currentToken(); ?>',
					invoiceid: maxposCheckoutInvoice.id,
					socid: chosenSocId,
					new_name: newCustName,
					new_phone: newCustPhone,
					price_level: window.maxposActivePriceLevel || 1
				}, function(cres) {
					if (!cres || !cres.ok) {
						maxposPayBusy = false;
						$('#maxpos-checkout-confirm-btn').prop('disabled', false).text('Guardar Factura a Crédito (Intro)');
						$('#maxpos-checkout-error').text((cres && cres.error) ? cres.error : 'No se pudo asignar el cliente de crédito.').show();
						return;
					}
					maxposCheckoutInvoice.socid = cres.socid;
					$('#thirdpartyid').val(cres.socid);
					$('#idcustomer').val(cres.socid);
					if ($('#customer').length) $('#customer').text(cres.name);
					$('#maxpos-credit-sel').val('0');
					$('#maxpos-credit-new-name').val('');
					$('#maxpos-credit-new-phone').val('');
					$('#maxpos-panel-cred-sel').val('0');
					$('#maxpos-panel-cred-new').val('');
					maxposPayBusy = false;
					window.MaxPosConfirmCheckout();
				}, 'json').fail(function() {
					maxposPayBusy = false;
					$('#maxpos-checkout-confirm-btn').prop('disabled', false).text('Guardar Factura a Crédito (Intro)');
					$('#maxpos-checkout-error').text('Error de conexión asignando el cliente.').show();
				});
				return;
			}
		} else {
			if (isNaN(received) || received < 0) {
				$('#maxpos-checkout-error').text('Ingresa un valor recibido válido (ej: 20000) o déjalo vacío para pago exacto.').show();
				$('#maxpos-pay-received').focus().select();
				return;
			}
			if (received + 0.01 < total) {
				$('#maxpos-checkout-error').text('El valor recibido (' + MaxPosFormatCOP(received) + ') es menor al total (' + MaxPosFormatCOP(total) + '). Para pagos divididos usa "Pago dividido / clásico".').show();
				$('#maxpos-pay-received').focus().select();
				return;
			}
		}

		var excess = (!isCredit && maxposPayMethod === 'LIQ' && received > total) ? Math.round((received - total) * 100) / 100 : 0;
		var amountToRecord = isCredit ? 0 : (Math.round(total * 100) / 100);
		var targetInvId = maxposCheckoutInvoice.id;
		var usedPayMethod = maxposPayMethod;

		maxposPayBusy = true;
		$('#maxpos-checkout-error').hide();
		$('#maxpos-checkout-confirm-btn').prop('disabled', true).text(isCredit ? 'Registrando crédito...' : 'Facturando en caja...');

		var url = 'invoice.php?place=' + encodeURIComponent(place)
			+ '&action=valid&token=<?php echo currentToken(); ?>'
			+ '&pay=' + encodeURIComponent(usedPayMethod)
			+ '&amount=' + encodeURIComponent(amountToRecord)
			+ '&excess=' + encodeURIComponent(excess)
			+ '&invoiceid=' + encodeURIComponent(targetInvId);

		$('#poslines').load(url, function(responseTxt, loadStatus) {
			if (loadStatus === 'error') {
				maxposPayBusy = false;
				$('#maxpos-checkout-confirm-btn').prop('disabled', false).text('✅ Facturar y Ver Ticket (Intro)');
				$('#maxpos-checkout-error').text('Error de conexión con la caja. Verifica que Apache/XAMPP esté activo y recarga con Ctrl+F5.').show();
				return;
			}
			$.getJSON('<?php echo DOL_URL_ROOT; ?>/takepos/ajax/ajax.php?action=getInvoice&token=<?php echo currentToken(); ?>&id=' + targetInvId, function(updatedInv) {
				maxposPayBusy = false;
				var okValidated = updatedInv && (isCredit ? (parseInt(updatedInv.status, 10) >= 1 || parseInt(updatedInv.statut, 10) >= 1) : (parseInt(updatedInv.paye, 10) === 1));
				if (!okValidated) {
					$('#maxpos-checkout-confirm-btn').prop('disabled', false).text('✅ Facturar y Ver Ticket (Intro)');
					$('#maxpos-checkout-error').text('No se pudo validar la factura. Recarga con Ctrl+F5 si expiró la sesión o revisa el panel izquierdo.').show();
					return;
				}
				MaxPosToggleEditMode(false);
				maxposLastReceiptId = updatedInv.id;
				maxposLastReceiptPaid = false;
				place = billedPlace;
				MaxPosResetActiveCajaNow(billedPlace);
				var chosenDate = ($('#maxpos-pay-date').val() || '').trim();
				var todayStr = '<?php echo date('Y-m-d'); ?>';
				var paySummary = {
					ref: updatedInv.ref,
					total: total,
					received: received,
					change: excess,
					method: isCredit ? 'CRÉDITO / FIADO' : (usedPayMethod === 'LIQ' ? 'Efectivo' : (usedPayMethod === 'CB' ? 'Tarjeta' : 'Transferencia')),
					alreadyReset: true
				};
				if (chosenDate && chosenDate !== todayStr) {
					$.post('<?php echo DOL_URL_ROOT; ?>/custom/maxpos/api.php', {
						action: 'set_invoice_date',
						token: '<?php echo currentToken(); ?>',
						facid: updatedInv.id,
						date: chosenDate
					}).always(function() {
						window.MaxPosOpenReceiptPreview(updatedInv.id, 0, paySummary);
					});
				} else {
					window.MaxPosOpenReceiptPreview(updatedInv.id, 0, paySummary);
				}
			}).fail(function() {
				maxposPayBusy = false;
				$('#maxpos-checkout-confirm-btn').prop('disabled', false).text('✅ Facturar y Ver Ticket (Intro)');
				$('#maxpos-checkout-error').text('Error consultando la factura validada. Recarga con Ctrl+F5 si se reinició el servidor.').show();
			});
		});
	};

	window.MaxPosOpenReceiptPreview = function(facid, gift, paySummary) {
		var id = parseInt(facid, 10) || parseInt($('#invoiceid').val(), 10) || maxposLastReceiptId || 0;
		if (!id) {
			MaxPosShowToast('No hay ticket disponible para previsualizar.');
			return;
		}
		MaxPosCloseModals();
		maxposLastReceiptId = id;
		maxposLastPrintTs = 0;
		if (paySummary) {
			maxposLastReceiptPaid = !paySummary.alreadyReset;
			$('#maxpos-receipt-title').text('🧾 Factura ' + paySummary.ref + ' — Vista previa');
			$('#maxpos-receipt-banner').html(
				'<span>✅ ' + MaxPosEscapeHtml(paySummary.ref) + ' (' + MaxPosEscapeHtml(paySummary.method) + ')</span>' +
				'<span>Total: ' + MaxPosFormatCOP(paySummary.total) + '</span>' +
				'<span>Recibido: ' + MaxPosFormatCOP(paySummary.received) + '</span>' +
				'<span style="font-size:17px;color:#111111;">VUELTO: ' + MaxPosFormatCOP(paySummary.change) + '</span>'
			).show();
		} else {
			$('#maxpos-receipt-title').text('🧾 Vista previa del ticket');
			$('#maxpos-receipt-banner').hide();
		}
		$('#maxpos-receipt-letter-link').attr('href', '<?php echo DOL_URL_ROOT; ?>/custom/maxpos/invoice_print.php?facid=' + id).show();
		$('#maxpos-receipt-card-link').attr('href', '<?php echo DOL_URL_ROOT; ?>/compta/facture/card.php?facid=' + id).show();
		$('#maxpos-receipt-iframe').attr('src', 'receipt.php?facid=' + id + '&gift=' + (gift ? 1 : 0) + '&forcenoautoopen=1&_ts=' + Date.now());
		MaxPosUpdateThermalPrintButton();
		$('#MaxPosReceiptModal').addClass('open');
		setTimeout(function() {
			$('#maxpos-receipt-print-btn').focus();
		}, 120);
	};

	var maxposThermalCfg = {
		enabled: <?php echo (getDolGlobalString('MAXPOS_THERMAL_ENABLED', '') === '0') ? 'false' : 'true'; ?>,
		printer: <?php echo json_encode((string) getDolGlobalString('MAXPOS_THERMAL_PRINTER', '')); ?>,
		loaded: false,
		printing: false
	};
	var maxposLastPrintTs = 0;

	function MaxPosUpdateThermalPrintButton() {
		var $btn = $('#maxpos-receipt-print-btn');
		var $hint = $('#maxpos-receipt-hint');
		if (maxposThermalCfg.enabled && maxposThermalCfg.printer) {
			$btn.text('⚡ Imprimir Directo ' + maxposThermalCfg.printer + ' (Av Pág)');
			$hint.html('Impresión directa ESC/POS activa en <b>' + MaxPosEscapeHtml(maxposThermalCfg.printer) + '</b> (corte automático, sin gastar rollo). Presiona <b>Av Pág</b> o <b>Intro</b> para imprimir, o <b>Esc</b> para nueva venta.');
		} else {
			$btn.text('🖨️ Imprimir Tirilla (Av Pág)');
			$hint.html('Revisa el ticket arriba. Presiona <b>Av Pág</b> o <b>Intro</b> para imprimir, o <b>Esc</b> para cerrar y pasar a una nueva venta.');
		}
	}

	function MaxPosLoadThermalConfig() {
		$.getJSON('<?php echo DOL_URL_ROOT; ?>/custom/maxpos/api_print.php', {
			action: 'list_printers',
			token: '<?php echo currentToken(); ?>'
		}, function(res) {
			if (res && res.ok && res.config) {
				maxposThermalCfg.enabled = (parseInt(res.config.enabled, 10) === 1 && !!res.config.printer);
				maxposThermalCfg.printer = res.config.printer || '';
				maxposThermalCfg.loaded = true;
				MaxPosUpdateThermalPrintButton();
			}
		});
	}

	window.MaxPosPrintReceiptBrowser = function() {
		var iframe = document.getElementById('maxpos-receipt-iframe');
		if (!iframe || !iframe.contentWindow) return;
		try {
			iframe.contentWindow.focus();
			iframe.contentWindow.print();
		} catch (err) {
			window.open(iframe.src, '_blank', 'width=420,height=680');
		}
	};

	window.MaxPosPrintCurrentReceipt = function() {
		var nowTs = Date.now();
		if (nowTs - maxposLastPrintTs < 1800) {
			return;
		}
		maxposLastPrintTs = nowTs;
		if (maxposThermalCfg.enabled && maxposThermalCfg.printer && maxposLastReceiptId > 0) {
			if (maxposThermalCfg.printing) return;
			maxposThermalCfg.printing = true;
			var $btn = $('#maxpos-receipt-print-btn');
			$btn.prop('disabled', true).text('⏳ Enviando a ' + maxposThermalCfg.printer + '...');
			$.post('<?php echo DOL_URL_ROOT; ?>/custom/maxpos/api_print.php', {
				action: 'print_receipt',
				token: '<?php echo currentToken(); ?>',
				facid: maxposLastReceiptId,
				gift: 0
			}, function(res) {
				maxposThermalCfg.printing = false;
				$btn.prop('disabled', false);
				MaxPosUpdateThermalPrintButton();
				if (res && res.ok) {
					MaxPosBeep(true);
					MaxPosShowToast('✅ Tirilla impresa en ' + (res.printer || maxposThermalCfg.printer) + ' (corte automático)');
					setTimeout(function() {
						if ($('#MaxPosReceiptModal').hasClass('open')) {
							MaxPosFinishAndNewSale();
						}
					}, 650);
				} else {
					maxposLastPrintTs = 0;
					MaxPosBeep(false);
					MaxPosShowToast('⚠️ Error impresión directa: ' + ((res && res.error) ? res.error : 'Desconocido') + ' — Usa el botón Navegador.');
				}
			}, 'json').fail(function() {
				maxposThermalCfg.printing = false;
				maxposLastPrintTs = 0;
				$btn.prop('disabled', false);
				MaxPosUpdateThermalPrintButton();
				MaxPosShowToast('⚠️ No respondió la impresión directa. Recarga con Ctrl+F5 o usa 🖨️ Navegador.');
			});
			return;
		}
		window.MaxPosPrintReceiptBrowser();
	};

	function MaxPosResetActiveCajaNow(targetPlace) {
		var curPl = (targetPlace !== undefined && targetPlace !== null && String(targetPlace) !== '') ? String(targetPlace) : String(place || '0');
		place = curPl;
		invoiceid = 0;
		selectedline = 0;
		maxposCheckoutInvoice = null;
		MaxPosToggleEditMode(false);
		MaxPosToggleCreditSale(false);
		maxposSlotState[curPl] = { lines: 0, total_ttc: 0, price_level: 1, customer: 'Consumidor Final' };
		$('#invoiceid').val('');
		$('#idcustomer').val('');
		$('#thirdpartyid').val('<?php echo (int) getDolGlobalInt('CASHDESK_ID_THIRDPARTY1', 2); ?>');
		if ($('#customer').length) $('#customer').text('Consumidor Final');
		MaxPosRenderPriceListUI(1);
		MaxPosRenderFloatingCajas();
		MaxPosUpdateRegisterPanel();
		$('#poslines').load('invoice.php?place=' + encodeURIComponent(curPl), function() {
			place = curPl;
			MaxPosRefreshHoldBadge();
			MaxPosUpdateRegisterPanel();
		});
	}

	window.MaxPosFinishAndNewSale = function() {
		MaxPosCloseModals();
		$('#maxpos-receipt-iframe').attr('src', 'about:blank');
		if (maxposLastReceiptPaid) {
			maxposLastReceiptPaid = false;
			MaxPosResetActiveCajaNow();
		}
		if (typeof ClearSearch === 'function') ClearSearch(true);
		if (typeof setFocusOnSearchField === 'function') setFocusOnSearchField();
	};

	// Redirigir botón nativo "Pagar" de TakePOS a nuestra ventana de cobro con vuelto y previa
	window.CloseBill = function() {
		window.MaxPosHandlePayOrPrint();
	};

	$(document).ready(function() {
		$('#maxpos-search-input').on('input', function() {
			var val = $(this).val();
			if (maxposSearchTimer) clearTimeout(maxposSearchTimer);
			maxposSearchTimer = setTimeout(function() {
				MaxPosRunSearch(val);
			}, 150);
		});

		$('#maxpos-search-input').on('keydown', function(e) {
			if (e.key === 'ArrowDown') {
				e.preventDefault();
				if (maxposResults.length > 0) {
					maxposActiveIdx = (maxposActiveIdx + 1) % maxposResults.length;
					MaxPosRenderSearchRows();
				}
			} else if (e.key === 'ArrowUp') {
				e.preventDefault();
				if (maxposResults.length > 0) {
					maxposActiveIdx = (maxposActiveIdx - 1 + maxposResults.length) % maxposResults.length;
					MaxPosRenderSearchRows();
				}
			} else if (e.key === 'Enter') {
				e.preventDefault();
				var rawIn = ($('#maxpos-search-input').val() || '').trim();
				var mulMatch = rawIn.match(/^(\d+(?:[.,]\d+)?)\s*[*xX]\s*(.+)$/);
				var mulQty = mulMatch ? parseFloat(mulMatch[1].replace(',', '.')) : 1;
				if (maxposResults[maxposActiveIdx]) {
					var chosen = Object.assign({}, maxposResults[maxposActiveIdx], { qty: (mulQty > 0 ? mulQty : 1) });
					MaxPosBeep(true);
					MaxPosAddProductToTicket(chosen);
				}
			}
		});

		// Enter en el buscador principal #search: primero intenta escaneo exacto (soporta 5*codigo y código de barras exacto)
		$('#search').on('keydown', function(e) {
			if (e.key === 'Enter' || e.keyCode === 13) {
				var val = ($(this).val() || '').trim();
				if (val !== '') {
					e.preventDefault();
					e.stopPropagation();
					$(this).val('');
					MaxPosScanBarcode(val);
				}
			}
		});

		$('#maxpos-mix-cash, #maxpos-mix-other').on('keydown', function(e) {
			if (e.key === 'Enter') {
				e.preventDefault();
				e.stopPropagation();
				MaxPosConfirmCheckout();
			}
		});

		$('#maxpos-panel-cred-new').on('keydown', function(e) {
			if (e.key === 'Enter') {
				e.preventDefault();
				e.stopPropagation();
				MaxPosHandlePayOrPrint();
			}
		});

		MaxPosRenderFloatingCajas();
		MaxPosUpdateRegisterPanel();
		MaxPosRefreshHoldBadge();
		MaxPosLoadThermalConfig();
		// Auto-reconectar báscula serial previamente autorizada (sin pedir permiso de nuevo)
		if ('serial' in navigator) {
			navigator.serial.getPorts().then(function(ports) {
				if (ports && ports.length > 0 && !maxposScalePort) {
					window.MaxPosRequestScaleReading();
				}
			}).catch(function() {});
		}

		// Keep-alive heartbeat cada 4 min: mantiene sesión activa todo el turno y alerta si se cae Apache/sesión
		function MaxPosHeartbeat() {
			$.getJSON('<?php echo DOL_URL_ROOT; ?>/custom/maxpos/api.php', {
				action: 'ping',
				token: '<?php echo currentToken(); ?>'
			}).done(function(res) {
				if (res && res.ok) {
					$('#maxpos-conn-banner').remove();
				} else {
					MaxPosShowConnWarning('⚠️ Sesión vencida — Haz clic aquí para recargar la caja');
				}
			}).fail(function() {
				MaxPosShowConnWarning('⚠️ Servidor local desconectado — Ejecuta ABRIR_MAX_AHORRO.bat y haz clic aquí');
			});
		}
		function MaxPosShowConnWarning(msg) {
			if (!$('#maxpos-conn-banner').length) {
				$('<div id="maxpos-conn-banner" style="position:fixed;top:0;left:0;right:0;z-index:20000;background:#b91c1c;color:#fff;font-weight:800;font-size:14px;text-align:center;padding:8px 14px;cursor:pointer;box-shadow:0 3px 10px rgba(0,0,0,0.3);"></div>')
					.on('click', function() { window.location.reload(); })
					.appendTo('body');
			}
			$('#maxpos-conn-banner').text(msg);
		}
		setInterval(MaxPosHeartbeat, 240000);

		window.addEventListener('focus', function() {
			MaxPosRefreshHoldBadge();
		});

		$('#maxpos-weight-input').on('input', function() {
			MaxPosUpdateWeightPreview();
		});

		$('#maxpos-weight-input').on('keydown', function(e) {
			if (e.key === 'Enter') {
				e.preventDefault();
				MaxPosSubmitWeight();
			}
		});

		$('#maxpos-scale-input').on('input', function() {
			var w = MaxPosParseScaleWeight($(this).val());
			if (!isNaN(w) && w > 0) {
				MaxPosUpdateScaleLcd(w);
			}
		});

		$('#maxpos-scale-input').on('keydown', function(e) {
			if (e.key === 'Enter') {
				e.preventDefault();
				MaxPosSubmitScale();
			}
		});

		$('#maxpos-price-input').on('keydown', function(e) {
			if (e.key === 'Enter') {
				e.preventDefault();
				MaxPosSubmitPrice();
			}
		});

		$('#maxpos-pay-received').on('input', function() {
			MaxPosRecalcChange();
		});

		$('#maxpos-pay-received').on('keydown', function(e) {
			if (e.key === 'Enter') {
				e.preventDefault();
				e.stopPropagation();
				MaxPosConfirmCheckout();
			}
		});

		$('.maxpos-overlay').on('click', function(e) {
			if (e.target === this) {
				if (this.id === 'MaxPosReceiptModal') {
					MaxPosFinishAndNewSale();
				} else {
					MaxPosCloseModals();
				}
			}
		});
	});

	window.addEventListener('keydown', function(e) {
		if ($('#colorbox').is(':visible')) {
			return;
		}
		var receiptOpen = $('#MaxPosReceiptModal').hasClass('open');
		var checkoutOpen = $('#MaxPosCheckoutModal').hasClass('open');
		var anyModalOpen = $('.maxpos-overlay.open').length > 0;

		if (e.key === 'Escape') {
			if (receiptOpen) {
				e.preventDefault();
				e.stopPropagation();
				MaxPosFinishAndNewSale();
				return;
			}
			if (anyModalOpen) {
				e.preventDefault();
				e.stopPropagation();
				MaxPosCloseModals();
				return;
			}
			if (window.maxposEditMode) {
				e.preventDefault();
				MaxPosToggleEditMode(false);
				return;
			}
		}

		// Av Pág (PageDown): Imprime si la vista previa está abierta, confirma si Cobro está abierto, o abre Cobro / Vista Previa
		if (e.key === 'PageDown' || e.keyCode === 34) {
			e.preventDefault();
			e.stopPropagation();
			if (e.repeat) return;
			if (receiptOpen) {
				MaxPosPrintCurrentReceipt();
			} else if (checkoutOpen) {
				MaxPosConfirmCheckout();
			} else {
				MaxPosHandlePayOrPrint();
			}
			return;
		}

		// Intro (Enter) dentro de Vista Previa o Cobro, o en pantalla principal cuando el buscador está vacío
		if (e.key === 'Enter' || e.keyCode === 13) {
			if (receiptOpen) {
				e.preventDefault();
				e.stopPropagation();
				if (e.repeat) return;
				MaxPosPrintCurrentReceipt();
				return;
			}
			if (checkoutOpen && document.activeElement && document.activeElement.id !== 'maxpos-pay-received') {
				e.preventDefault();
				e.stopPropagation();
				MaxPosConfirmCheckout();
				return;
			}
			if (!anyModalOpen) {
				if (maxposScanBuf.length >= 2 && (Date.now() - maxposScanLastTs) <= 350) {
					e.preventDefault();
					e.stopPropagation();
					var scannedQuick = maxposScanBuf;
					maxposScanBuf = '';
					MaxPosScanBarcode(scannedQuick);
					return;
				}
				// En Modo Edición (F4): Enter abre directo Cantidad/Peso (F5) del producto seleccionado sin mouse
				if (window.maxposEditMode && $('.posinvoiceline').length > 0) {
					e.preventDefault();
					e.stopPropagation();
					MaxPosOpenWeight();
					return;
				}
				var activeEl = document.activeElement;
				var tag = activeEl ? activeEl.tagName : '';
				var isSearchEmpty = (!$('#search').length || ($('#search').val() || '').trim() === '');
				var allowEnterPay = false;
				if (!activeEl || tag === 'BODY') {
					allowEnterPay = isSearchEmpty;
				} else if (activeEl.id === 'search' && isSearchEmpty) {
					allowEnterPay = true;
				}
				if (allowEnterPay && $('.posinvoiceline').length > 0) {
					e.preventDefault();
					e.stopPropagation();
					MaxPosHandlePayOrPrint();
					return;
				}
			}
		}

		// Navegación 100% con teclado en Modo Edición (F4): Flechas ↑ / ↓ y Supr
		if (!anyModalOpen && window.maxposEditMode) {
			if (e.key === 'ArrowUp') {
				e.preventDefault();
				e.stopPropagation();
				MaxPosMoveEditSelection(-1);
				return;
			}
			if (e.key === 'ArrowDown') {
				e.preventDefault();
				e.stopPropagation();
				MaxPosMoveEditSelection(1);
				return;
			}
			if (e.key === 'Delete') {
				e.preventDefault();
				e.stopPropagation();
				MaxPosDeleteSelectedLine();
				return;
			}
		}

		// Atajos rápidos de cantidad SIN necesidad de activar Editar (cuando #search está vacío): + / - / * / Supr
		if (!anyModalOpen && !e.ctrlKey && !e.altKey && !e.metaKey && $('.posinvoiceline').length > 0) {
			var curFocus = document.activeElement;
			var searchEmptyNow = (!$('#search').length || ($('#search').val() || '').trim() === '');
			var canQuickQty = window.maxposEditMode || !curFocus || curFocus.tagName === 'BODY' || (curFocus.id === 'search' && searchEmptyNow);
			if (canQuickQty) {
				if (e.key === '+' || e.code === 'NumpadAdd') {
					e.preventDefault();
					e.stopPropagation();
					MaxPosStepQty(1);
					return;
				}
				if (e.key === '-' || e.code === 'NumpadSubtract') {
					e.preventDefault();
					e.stopPropagation();
					MaxPosStepQty(-1);
					return;
				}
				if ((e.key === '*' || e.code === 'NumpadMultiply') && searchEmptyNow) {
					e.preventDefault();
					e.stopPropagation();
					MaxPosOpenWeight();
					return;
				}
				if (e.key === 'Delete' && searchEmptyNow && curFocus && curFocus.id !== 'search') {
					e.preventDefault();
					e.stopPropagation();
					MaxPosDeleteSelectedLine();
					return;
				}
			}
		}

		if (e.altKey && !e.ctrlKey && !e.metaKey && e.key >= '1' && e.key <= '9') {
			var slotIdx = parseInt(e.key, 10) - 1;
			e.preventDefault();
			e.stopPropagation();
			MaxPosSwitchFloatingCaja(String(slotIdx));
			return;
		}

		if (e.key === 'F2' || e.keyCode === 113) {
			e.preventDefault();
			e.stopPropagation();
			MaxPosSwitchPriceList(window.maxposActivePriceLevel === 2 ? 1 : 2);
		} else if (e.key === 'F12' || e.keyCode === 123) {
			e.preventDefault();
			e.stopPropagation();
			MaxPosOpenSearch();
		} else if ((e.key === 'F5' || e.keyCode === 116) && !e.ctrlKey && !e.shiftKey) {
			e.preventDefault();
			e.stopPropagation();
			MaxPosOpenWeight();
		} else if (e.key === 'F8' || e.keyCode === 119) {
			e.preventDefault();
			e.stopPropagation();
			MaxPosOpenScale();
		} else if (e.key === 'F6' || e.keyCode === 117) {
			e.preventDefault();
			e.stopPropagation();
			MaxPosOpenInvoiceName();
		} else if (e.key === 'F7' || e.keyCode === 118) {
			e.preventDefault();
			e.stopPropagation();
			MaxPosOpenPrice();
		} else if (e.key === 'F4' || e.keyCode === 115) {
			e.preventDefault();
			e.stopPropagation();
			MaxPosToggleEditMode();
		} else if (e.key === 'F9' || e.keyCode === 120) {
			e.preventDefault();
			e.stopPropagation();
			MaxPosOpenHoldModal();
		} else if (e.key === 'F10' || e.keyCode === 121) {
			e.preventDefault();
			e.stopPropagation();
			MaxPosReprintLastTicket();
		} else if (!anyModalOpen && !e.ctrlKey && !e.altKey && !e.metaKey) {
			// Captura global de pistola de código de barras aunque el foco se haya salido de #search
			var ae = document.activeElement;
			var aeTag = ae ? ae.tagName : '';
			var isTypingInInput = (aeTag === 'INPUT' || aeTag === 'TEXTAREA' || aeTag === 'SELECT');
			if (!isTypingInInput) {
				var nowTs = Date.now();
				if (nowTs - maxposScanLastTs > 220) {
					maxposScanBuf = '';
				}
				if (e.key && e.key.length === 1 && /[0-9a-zA-Z*xX.,-]/.test(e.key)) {
					maxposScanBuf += e.key;
					maxposScanLastTs = nowTs;
				} else if ((e.key === 'Enter' || e.keyCode === 13) && maxposScanBuf.length >= 2) {
					e.preventDefault();
					e.stopPropagation();
					var scanned = maxposScanBuf;
					maxposScanBuf = '';
					MaxPosScanBarcode(scanned);
				}
			}
		}
	}, true);
})();
</script>
</body>
<?php

llxFooter();

$db->close();
