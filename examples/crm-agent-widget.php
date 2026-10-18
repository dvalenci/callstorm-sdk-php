<?php

declare(strict_types=1);

/**
 * Consola de agente de Callstorm embebida en tu CRM (decisión #57).
 *
 * Flujo: el agente inicia sesión en el CRM → el backend pide a Callstorm un token de sesión para ese agente con la clave
 * de API de la cuenta (scope `settings:telephony`) → la página del CRM carga el loader y monta el widget con el token
 * → el agente se conecta, elige campaña, se pausa, recibe y hace llamadas y califica sin salir del CRM, y la página
 * recibe eventos (timbrando, conectada, terminada) con los datos del lead para abrir la ficha del cliente.
 *
 * Requisitos: cada agente del CRM está dado de alta en Callstorm (Configuración → Agentes, o `$client->agents()->create()`)
 * y tu base de datos guarda su `agentId` (`ag-…`). El token dura 8 h por defecto (máximo 12 h); cuando expira, el
 * widget emite `session.expired` y basta con pedir otro y llamar a `widget.setToken()` o recargar la página.
 *
 * Ejecución de ejemplo (PHP plano): VOXCORE_API_KEY=vx_test_… VOXCORE_AGENT_ID=ag-… php examples/crm-agent-widget.php
 */

require __DIR__ . '/../vendor/autoload.php';

use Callstorm\Client;
use Callstorm\Resource\Agents;

$client = new Client((string) getenv('VOXCORE_API_KEY'));
$agentId = (string) getenv('VOXCORE_AGENT_ID'); // el agentId de Callstorm guardado junto al usuario del CRM

// 1) Backend: token de sesión para el agente que acaba de entrar al CRM (idempotente por sesión del CRM).
$session = $client->agents()->sessionToken($agentId, 8 * 3600, 'crm-session-' . session_id());
$loaderUrl = Agents::loaderUrl($session); // https://app.callstorm.ai/embed/voxcore-agent.js

// 2) Página del CRM: el loader monta la consola en un <div> y relaya los eventos. El token nunca va en la URL.
$lang = 'es';
$tokenJson = json_encode($session['token'], JSON_THROW_ON_ERROR);
echo <<<HTML
<div id="voxcore-agent"></div>
<script src="{$loaderUrl}"></script>
<script>
  var widget = CallstormAgent.mount({
    container: '#voxcore-agent',
    token: {$tokenJson},
    lang: '{$lang}',
    height: '760px'
  });
  // Screen pop: al timbrar (o al conectar, en colas de conferencia) llega el lead con sus variables.
  widget.on('call.ringing', function (e) { openCustomer(e.call); });
  widget.on('call.connected', function (e) { openCustomer(e.call); });
  widget.on('call.updated', function (e) { openCustomer(e.call); }); // el lead llegó un instante después del evento
  widget.on('call.ended', function (e) { logCall(e.call); });        // transactionId, phone, talkSec, disposition
  widget.on('status', function (e) { showPresence(e.agent.status, e.agent.pauseReason); });
  widget.on('session.expired', function () { window.location.reload(); }); // el backend emite otro token
  // La página también puede actuar por el agente: widget.setStatus('PAUSED', 'LUNCH'), widget.join('cmp-…'), widget.hangup()
  function openCustomer(call) { if (call && call.lead) { console.log('Abrir ficha', call.phone, call.lead.name, call.lead.variables); } }
  function logCall(call) { console.log('Llamada terminada', call.transactionId, call.talkSec); }
  function showPresence(status, reason) { console.log('Agente', status, reason || ''); }
</script>
HTML;

/*
 * Laravel: lo mismo desde un controlador.
 *
 *   public function console(Request $request, \Callstorm\Client $voxcore)
 *   {
 *       $agentId = $request->user()->voxcore_agent_id;
 *       $session = $voxcore->agents()->sessionToken($agentId, 8 * 3600, 'crm-session-' . $request->session()->getId());
 *       return view('agents.console', ['token' => $session['token'], 'loaderUrl' => \Callstorm\Resource\Agents::loaderUrl($session)]);
 *   }
 *
 *   {{-- resources/views/agents/console.blade.php --}}
 *   <div id="voxcore-agent"></div>
 *   <script src="{{ $loaderUrl }}"></script>
 *   <script>var widget = CallstormAgent.mount({ container: '#voxcore-agent', token: @json($token), lang: 'es' });</script>
 *
 * Sin el loader (iframe a mano): <iframe src="{embedUrl}#token={token}&lang=es" allow="microphone; autoplay"></iframe>
 * — el token viaja en el fragmento (no llega al servidor) y la página lo retira de la barra de direcciones al cargar.
 */
