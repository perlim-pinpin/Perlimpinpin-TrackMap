<?php

/**
 * @package      Perlimpinpin TrackMap
 * @author       Perlimpinpin - https://www.perlimpinpin.fr
 * @copyright    Copyright (c) 2026 Perlimpin.fr All rights reserved
 * @license      GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Perlimpinpin\Plugin\Content\Perlimpinpintm\Field;

// Empêche l'accès direct au fichier
\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;

/**
 * Envoi d'un fichier .gpx dans un dossier déjà présent de /images/ (depuis l'administration du plugin).
 * Le fichier est envoyé par com_ajax (événement onAjaxPerlimpinpintm du plugin) : jeton de sécurité, droits et contenu sont vérifiés côté serveur.
 */
class GpxUploadField extends FormField
{
	protected $type = 'GpxUpload';

	protected function getLabel()
	{
		return '';
	}

	protected function getInput(): string
	{
		$app = Factory::getApplication();
		$app->getLanguage()->load('plg_content_perlimpinpintm', JPATH_ADMINISTRATOR);

		$folder = (string) ($this->form ? $this->form->getValue('gpxpath', 'params', 'gpx') : 'gpx');
		$id     = 'perlimpinpintm_upload';
		$e      = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

		$text = [
			'choose'  => Text::_('PERLIMPINPINTM_UP_ERR_NOFILE'),
			'sending' => Text::_('PERLIMPINPINTM_UP_SENDING'),
			'root'    => Text::_('PERLIMPINPINTM_UP_ROOT'),
			'error'   => Text::_('PERLIMPINPINTM_UP_ERR_GENERIC'),
		];
		foreach (['INFO', 'ORIGINAL', 'V_SIMPLIFY', 'V_WEIGHT', 'V_MAXPTS', 'V_ALL', 'NOTREACHED', 'DOWNLOAD', 'TOSERVER', 'COL_VERSION', 'COL_POINTS', 'COL_SIZE', 'COL_ERR', 'UNIT_KB', 'UNIT_MB', 'WORKING', 'ERR_CHECK'] as $key) {
			$text['red' . $key] = Text::_('PERLIMPINPINTM_RED_' . $key);
		}

		$config = [
			'url'    => Uri::base(true) . '/index.php?option=com_ajax&plugin=perlimpinpintm&group=content&format=json',
			'token'  => Session::getFormToken(),
			'folder' => $folder,
			'field'  => 'jform_params_gpxpath',
			'text'   => $text,
		];

		$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

		$js = 'document.addEventListener("DOMContentLoaded",function(){var C=' . json_encode($config, $flags) . ';' . <<<'JS'
var box=document.getElementById("perlimpinpintm_upload");if(!box){return;}
var cur=C.folder.replace(/^\/+|\/+$/g,"");var sel=box.querySelector("select"),inp=box.querySelector("input[type=file]"),btn=box.querySelector(".perlimpinpintm-up-send"),msg=box.querySelector(".perlimpinpintm-up-msg");
var rbtn=box.querySelector(".perlimpinpintm-red-open"),panel=box.querySelector(".perlimpinpintm-red"),rinfo=panel.querySelector(".perlimpinpintm-red-info"),rcalc=panel.querySelector(".perlimpinpintm-red-calc"),rmsg=panel.querySelector(".perlimpinpintm-red-msg"),rout=panel.querySelector(".perlimpinpintm-red-out");
var urls=[];
function say(t,ok){msg.textContent=t||"";msg.className="perlimpinpintm-up-msg "+(ok?"text-success":"text-danger");}
function rsay(t,ok){rmsg.textContent=t||"";rmsg.className="perlimpinpintm-red-msg mt-2 "+(ok?"text-success":"text-danger");}
function post(fd){fd.append("token","1");fd.append(C.token,"1");fd.append("folder",cur);
return fetch(C.url,{method:"POST",body:fd,credentials:"same-origin"}).then(function(r){return r.json();}).then(function(r){var d=Array.isArray(r.data)?r.data[0]:r.data;if(r.success===false&&!d){d={ok:false,error:r.message||C.text.error};}return d||{ok:false,error:C.text.error};});}
function load(){var fd=new FormData();fd.append("action","folders");post(fd).then(fill);}
function fill(d){var parts=cur?cur.split("/"):[],opts=[["",C.text.root]],acc="",i;
for(i=0;i<parts.length;i++){acc+=(i?"/":"")+parts[i];opts.push([acc,"/images/"+acc]);}
((d&&d.children)||[]).forEach(function(n){opts.push([(cur?cur+"/":"")+n,"\u21b3 /images/"+(cur?cur+"/":"")+n]);});
sel.innerHTML="";opts.forEach(function(x){var o=document.createElement("option");o.value=x[0];o.textContent=x[1];if(x[0]===cur){o.selected=true;}sel.appendChild(o);});}
function send(over,blob,bname){var fd=new FormData();fd.append("action","upload");if(blob){fd.append("gpxfile",blob,bname);}else{fd.append("gpxfile",inp.files[0]);}if(over){fd.append("overwrite","1");}say(C.text.sending,true);btn.disabled=true;
post(fd).then(function(d){btn.disabled=false;
if(d.ok){say(d.message,true);if(!blob){inp.value="";hidePanel();}return;}
if(d.code==="exists"&&window.confirm(d.error)){send(true,blob,bname);return;}
say(d.code==="exists"?"":d.error,false);}).catch(function(){btn.disabled=false;say(C.text.error,false);});}
btn.addEventListener("click",function(e){e.preventDefault();if(!inp.files.length){say(C.text.choose,false);return;}send(false);});
sel.addEventListener("change",function(){say("",true);cur=sel.value;load();});
var f=document.getElementById(C.field);if(f){f.addEventListener("change",function(){cur=f.value.replace(/^\/+|\/+$/g,"");load();});}
/* Réduction du nombre de points */
function fmtSize(n){return n>=1048576?(n/1048576).toLocaleString(undefined,{maximumFractionDigits:2})+" "+C.text.redUNIT_MB:Math.max(1,Math.round(n/1024)).toLocaleString()+" "+C.text.redUNIT_KB;}
function fmtNum(n){return Number(n).toLocaleString();}
function sp(t,a){var i=0;return t.replace(/%(?:\d\$)?s/g,function(){return String(a[i++]);});}
function clearOut(){urls.forEach(function(u){URL.revokeObjectURL(u);});urls=[];rout.innerHTML="";}
function hidePanel(){panel.hidden=true;clearOut();rinfo.textContent="";rsay("",true);}
inp.addEventListener("change",hidePanel);
function cell(tr,t,tag){var c=document.createElement(tag||"td");c.textContent=t;tr.appendChild(c);return c;}
function reduceBody(){var fd=new FormData();fd.append("action","reduce");fd.append("gpxfile",inp.files[0]);var any=false;
panel.querySelectorAll("input[type=checkbox]").forEach(function(cb){if(cb.checked){any=true;fd.append(cb.getAttribute("data-k"),panel.querySelector("input[data-v="+cb.getAttribute("data-k")+"]").value);}});
return any?fd:null;}
rbtn.addEventListener("click",function(e){e.preventDefault();if(!inp.files.length){say(C.text.choose,false);return;}
say("",true);hidePanel();panel.hidden=false;rsay(C.text.redWORKING,true);var fd=new FormData();fd.append("action","analyse");fd.append("gpxfile",inp.files[0]);
post(fd).then(function(d){if(!d.ok){rsay(d.error,false);return;}rsay("",true);panel.setAttribute("data-name",d.name);panel.setAttribute("data-bytes",d.bytes);panel.setAttribute("data-points",d.points);
rinfo.textContent=sp(C.text.redINFO,[d.name,fmtSize(d.bytes),fmtNum(d.points),d.segments]);}).catch(function(){rsay(C.text.error,false);});});
rcalc.addEventListener("click",function(e){e.preventDefault();var fd=reduceBody();if(!fd){rsay(C.text.redERR_CHECK,false);return;}
clearOut();rsay(C.text.redWORKING,true);rcalc.disabled=true;
post(fd).then(function(d){rcalc.disabled=false;if(!d.ok){rsay(d.error,false);return;}rsay("",true);showVersions(d);}).catch(function(){rcalc.disabled=false;rsay(C.text.error,false);});});
function label(v,vals){var m={simplify:C.text.redV_SIMPLIFY,weight:C.text.redV_WEIGHT,maxpts:C.text.redV_MAXPTS,all:C.text.redV_ALL};return sp(m[v.kind],[vals[v.kind]]);}
function suffix(v,vals){var m={simplify:"-simplifie-"+vals.simplify+"m",weight:"-max-"+vals.weight+"ko",maxpts:"-max-"+vals.maxpts+"pts",all:"-reduit"};return m[v.kind].replace(/[^A-Za-z0-9_.\-]/g,"");}
function showVersions(d){var vals={};panel.querySelectorAll("input[type=checkbox]").forEach(function(cb){vals[cb.getAttribute("data-k")]=panel.querySelector("input[data-v="+cb.getAttribute("data-k")+"]").value;});
var tb=document.createElement("table");tb.className="table table-sm table-striped align-middle";var th=document.createElement("thead"),tr=document.createElement("tr");
[C.text.redCOL_VERSION,C.text.redCOL_POINTS,C.text.redCOL_SIZE,C.text.redCOL_ERR,""].forEach(function(t){cell(tr,t,"th");});th.appendChild(tr);tb.appendChild(th);
var body=document.createElement("tbody");tr=document.createElement("tr");cell(tr,C.text.redORIGINAL);cell(tr,fmtNum(d.points));cell(tr,fmtSize(d.bytes));cell(tr,"0");cell(tr,"");body.appendChild(tr);
var base=String(d.name).replace(/\.gpx$/i,"");
d.versions.forEach(function(v){tr=document.createElement("tr");var l=label(v,vals);if(!v.reached){l+=" \u26a0 "+C.text.redNOTREACHED;}cell(tr,l);cell(tr,fmtNum(v.points));cell(tr,fmtSize(v.bytes));cell(tr,String(v.error).replace(".",",")+" m");
var td=document.createElement("td");td.className="text-nowrap";var fname=base+suffix(v,vals)+".gpx";var blob=new Blob([v.gpx],{type:"application/gpx+xml"});var url=URL.createObjectURL(blob);urls.push(url);
var a=document.createElement("a");a.className="btn btn-sm btn-primary me-1";a.href=url;a.download=fname;a.textContent=C.text.redDOWNLOAD;td.appendChild(a);
var b=document.createElement("button");b.type="button";b.className="btn btn-sm btn-outline-secondary";b.textContent=C.text.redTOSERVER;b.addEventListener("click",function(){send(false,blob,fname);});td.appendChild(b);
tr.appendChild(td);body.appendChild(tr);});
tb.appendChild(body);rout.appendChild(tb);}
load();
JS . '});';

		Factory::getApplication()->getDocument()->getWebAssetManager()->addInlineScript($js);

		return '<div id="' . $id . '" class="perlimpinpintm-upload">'
			. '<label class="form-label fw-bold" for="perlimpinpintm_up_folder">' . $e(Text::_('PERLIMPINPINTM_UP_FOLDER')) . '</label>'
			. '<select id="perlimpinpintm_up_folder" class="form-select mb-2" style="max-width:36em"></select>'
			. '<div class="input-group mb-2" style="max-width:36em">'
			. '<input type="file" class="form-control">'
			. '<button type="button" class="btn btn-primary perlimpinpintm-up-send">' . $e(Text::_('PERLIMPINPINTM_UP_BUTTON')) . '</button>'
			. '<button type="button" class="btn btn-outline-secondary perlimpinpintm-red-open">' . $e(Text::_('PERLIMPINPINTM_RED_BUTTON')) . '</button>'
			. '</div>'
			. '<div class="perlimpinpintm-up-msg" role="status"></div>'
			. $this->reducePanel($e)
			. '<div class="small mt-2">' . Text::_('PERLIMPINPINTM_UP_HELP') . '</div>'
			. '</div>';
	}

	// Cadre « Réduire le nombre de points » : cases à cocher, valeurs, résultats (rempli par le JavaScript ci-dessus)
	private function reducePanel(callable $e): string
	{
		$row = static fn (string $k, string $label, string $value, string $step, string $unit): string
			=> '<div class="mb-2"><label class="form-check-label d-flex flex-wrap align-items-center gap-2">'
			. '<input type="checkbox" class="form-check-input mt-0" data-k="' . $k . '"> ' . $label
			. ' <input type="number" class="form-control form-control-sm" style="width:8em" data-v="' . $k . '" min="0" step="' . $step . '" value="' . $value . '">' . $unit
			. '</label></div>';

		return '<div class="perlimpinpintm-red border rounded p-3 mt-3" style="max-width:52em" hidden>'
			. '<div class="fw-bold mb-1">' . $e(Text::_('PERLIMPINPINTM_RED_TITLE')) . '</div>'
			. '<div class="perlimpinpintm-red-info small mb-2"></div>'
			. $row('simplify', $e(Text::_('PERLIMPINPINTM_RED_SIMPLIFY')), '5', 'any', ' m')
			. $row('weight', $e(Text::_('PERLIMPINPINTM_RED_WEIGHT')), '500', '1', ' ' . $e(Text::_('PERLIMPINPINTM_RED_UNIT_KB')))
			. $row('maxpts', $e(Text::_('PERLIMPINPINTM_RED_MAXPTS')), '2000', '1', '')
			. '<button type="button" class="btn btn-primary btn-sm perlimpinpintm-red-calc">' . $e(Text::_('PERLIMPINPINTM_RED_CALC')) . '</button>'
			. '<div class="perlimpinpintm-red-msg mt-2" role="status"></div>'
			. '<div class="perlimpinpintm-red-out mt-2"></div>'
			. '<div class="small text-muted mt-2">' . $e(Text::_('PERLIMPINPINTM_RED_NOTE')) . '</div>'
			. '</div>';
	}
}
