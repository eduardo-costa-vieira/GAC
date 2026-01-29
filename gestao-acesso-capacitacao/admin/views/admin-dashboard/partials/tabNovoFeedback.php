<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>

<h2 style="color: var(--primary-color);"><i class="fas fa-edit"></i> Novo Feedback</h2>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
<?php wp_nonce_field( 'gac_admin_feedback_create', 'gac_admin_nonce' ); ?>
<?php wp_nonce_field( 'gac_items_nonce', 'gac_items_nonce' ); ?>
<input type="hidden" name="action" value="gac_admin_feedback_create" />
<input type="hidden" name="tab" value="novo-feedback" />

<div class="form-section">
<h3><i class="fas fa-info-circle"></i> Dados Principais</h3>
<div class="grid-2-cols"><div class="form-group"><label for="nivelFeedback">Equipe:</label><select id="nivelFeedback" name="level" required="">
    <option value=""><?php esc_html_e( 'Selecione o Equipe', 'gac' ); ?></option>
<?php foreach ( \GAC\Settings::get_levels() as $nivel ) : ?>
    <option value="<?php echo esc_attr( $nivel ); ?>"><?php echo esc_html( $nivel ); ?></option>
<?php endforeach; ?>
    <option value="Todos"><?php esc_html_e( 'Todos', 'gac' ); ?></option>
</select></div><div class="form-group"><label for="profissional">Profissional:</label>
<select id="profissional" name="user_id">
    <option value=""><?php esc_html_e( 'Selecione o Profissional', 'gac' ); ?></option>
    <option value="todos" data-nivel="Todos"><?php esc_html_e( 'Todos', 'gac' ); ?></option>
    <?php
    $professionals_nf = \GAC\Professionals_Controller::get_professionals();
    if ( ! empty( $professionals_nf ) ) :
        foreach ( $professionals_nf as $prof_nf ) :
            $nivel_nf = get_user_meta( $prof_nf->ID, '_gac_level', true );
            ?>
            <option value="<?php echo esc_attr( $prof_nf->ID ); ?>"
                    data-nivel="<?php echo esc_attr( $nivel_nf ); ?>">
                <?php echo esc_html( $prof_nf->display_name ); ?>
            </option>
            <?php
        endforeach;
    endif;
    ?>
</select></div></div>
<div class="grid-2-cols">
<div class="form-group">
<label for="atendimentoId">Número do Chamado:</label>
<input id="atendimentoId" name="atendimento_id" placeholder="Ex: X5678" type="text"/>
</div>

</div>
</div>
<div class="form-section">
<h3><i class="fas fa-star"></i> Detalhes da Avaliação</h3>
<div class="grid-2-cols">
<div class="form-group">
<label for="tipo">Tipo de Feedback:</label>
<select id="tipo" name="type" required=""><option value="">Selecione o Tipo</option><option value="correcao">Correção</option><option value="alerta">Alerta</option><option value="informativo">Informativo/Dica</option><option value="nova_publicacao">Nova Publicação</option></select>
</div>
<div class="form-group">
<label for="severidade">Severidade:</label>
<select id="severidade" name="severity" required="">
<option value="">Selecione a Severidade</option>
<option value="baixa">Baixa</option>
<option value="media">Média</option>
<option value="alta">Alta</option>
</select>
</div>
</div>
<div class="grid-2-cols">
<div class="form-group">
<label for="id_post"><i class="fas fa-hashtag"></i> ID da Instrução (Opcional)</label>
<input id="id_post" name="instruction_id" placeholder="Ex: 515" type="text"/>

<div id="gac_instruction_items_box" style="margin-top:10px; display:none;">
  <div style="font-weight:600; margin-bottom:6px;">Selecione os itens da instrução (opcional)</div>
  <div id="gac_instruction_items_list" style="display:grid; grid-template-columns: 1fr 1fr; gap:6px; max-height:220px; overflow:auto; padding-right:6px;"></div>
  <div class="description" style="margin-top:6px;">Marque um ou mais itens para preencher automaticamente o campo acima.</div>
</div>
</div>
</div>

<div class="form-group">
<label for="item_post"><i class="fas fa-list-ol"></i> Item dentro da Instrução (Opcional)</label>
<input id="item_post" name="item_post" placeholder="Ex: 5.3 ..." type="text"/>
<div id="gac_instruction_items_box" style="margin-top:10px; display:none;">
  <div style="font-weight:600; margin-bottom:6px;">Selecione os itens da instrução (opcional)</div>
  <div id="gac_instruction_items_list" style="display:grid; grid-template-columns: 1fr 1fr; gap:6px; max-height:220px; overflow:auto; padding-right:6px;"></div>
  <div class="description" style="margin-top:6px;">Marque um ou mais itens para preencher automaticamente o campo acima.</div>
</div>
</div>
</div>
<div class="form-group">
<label for="mensagemFeedback">Mensagem Detalhada do Feedback:</label>
<textarea id="mensagemFeedback" name="message" placeholder="Ex: O atendimento foi cordial, mas a solução demorou 15 minutos. Favor revisar a etapa 3 do fluxograma Z." required="" rows="6"></textarea>
</div>
</div>
<div class="form-section">
<h3><i class="fas fa-link"></i> Referências e Anexos</h3>
<div class="form-group">
<label for="referencia">Link da Gravação ou Evidência:</label>
<input id="referencia" name="reference" placeholder="Ex: Link para o Post 223: Fluxograma de Solução Rápida (Opcional)" type="text"/>
</div>
<div class="form-group">
<label><i class="fas fa-paperclip"></i> Anexos (Gravação, Screenshots)</label>
<button class="btn-upload" type="button"><i class="fas fa-cloud-upload-alt"></i> Upload de Arquivos</button>
<span class="help-text">Formatos permitidos: .mp4, .mp3, .png, .pdf.</span>
</div>
</div>
<div class="gac-form-row" >
  <label class="gac-checkbox">
    <input type="checkbox" name="gac_medal_candidate" value="1" />
    <span><?php esc_html_e( 'Marcar este feedback como elegível para medalha (feedback positivo)', 'gac' ); ?></span>
  </label>
</div>
<div class="gac-form-actions">
<button class="button button-primary gac-btn-spaced" type="submit">
<i class="fas fa-paper-plane"></i> Enviar Feedback
                </button>
</div>
</form>



<script>
jQuery(document).ready(function($){
  var idInput   = document.getElementById('id_post');
  var itemInput = document.getElementById('item_post');
  var itemsJson = document.getElementById('items_json');
  var fetchBtn  = document.getElementById('gac_fetch_items_btn');
  var debounceTimer = null;

  var lastItems = [];      // full items from server
  var selected = {};       // value => item

  function syncHidden(){
    if(!itemsJson){ return; }
    var arr = Object.keys(selected).map(function(k){ return selected[k]; });
    itemsJson.value = JSON.stringify(arr);
    // Compat: preencher item_post com o primeiro selecionado, se existir
    var keys = Object.keys(selected);
    if(itemInput){
      itemInput.value = keys.length ? keys[0] : (itemInput.value || '');
    }
  }

  function toggleSelect(item){
    var v = item.value || '';
    if(!v){ return; }
    if(selected[v]){
      delete selected[v];
    }else{
      selected[v] = { value: item.value || '', text: item.text || '', url: item.url || '' };
    }
    syncHidden();
    renderItems(lastItems);
  }

  function renderItems(items){
    var box  = document.getElementById('gac_instruction_items_box');
    var list = document.getElementById('gac_instruction_items_list');
    if(!box || !list){ return; }

    box.style.display = 'block';
    list.innerHTML = '';

    if(!items || !items.length){
      list.innerHTML = '<div style="grid-column:1/-1; padding:8px; background:#f8f9fa; border:1px dashed #ced4da; border-radius:4px;">Instrução sem itens.</div>';
      return;
    }

    items.forEach(function(it){
      var text  = (it && it.text) ? it.text : '';
      var url   = (it && it.url) ? it.url : '';
      var value = (it && typeof it.value !== 'undefined') ? (it.value || '') : '';

      if(!text){ return; }

      var row = document.createElement('div');
      row.className = 'gac-instruction-item' + (selected[value] ? ' is-selected' : '');

      var cb = document.createElement('input');
      cb.type = 'checkbox';
      cb.className = 'gac-item-checkbox';
      cb.style.appearance = 'auto';
      cb.style.webkitAppearance = 'checkbox';
      cb.style.mozAppearance = 'checkbox';
      cb.style.mozAppearance = 'checkbox';
      cb.checked = !!selected[value];
      cb.style.marginTop = '3px';

      var body = document.createElement('div');
      body.style.flex = '1';

      var label = document.createElement('div');
      label.className = 'gac-item-text';
      label.textContent = text;
      label.style.fontSize = '12px';
      label.style.lineHeight = '1.3';
      label.style.cursor = 'pointer';

      var actions = document.createElement('div');
      actions.className = 'gac-item-actions';
      actions.style.marginTop = '4px';

      if(url){
        var a = document.createElement('a');
        a.href = url;
        a.target = '_blank';
        a.rel = 'noopener';
        a.textContent = 'Ver no documento';
        a.className = 'gac-item-link';
        actions.appendChild(a);
      }

      body.appendChild(label);
      if(url){ body.appendChild(actions); }

      cb.addEventListener('change', function(){
        toggleSelect({ value:value, text:text, url:url });
      });
      label.addEventListener('click', function(){
        toggleSelect({ value:value, text:text, url:url });
      });

      row.appendChild(cb);
      row.appendChild(body);
      list.appendChild(row);
    });
  }

  function fetchItems(postId){
    var nonceField = document.getElementById('gac_items_nonce');
    var nonce = nonceField ? nonceField.value : '';

    lastItems = [];
    renderItems([{text:'Carregando itens...', url:'', value:''}]);

    $.post(ajaxurl, { action: 'gac_get_instruction_items', post_id: postId, nonce: nonce })
      .done(function(resp){
        try{
          if(resp && resp.success && resp.data && resp.data.items){
            lastItems = resp.data.items || [];
            // reset selection when instruction changes
            selected = {};
            syncHidden();
            renderItems(lastItems);
          }else{
            lastItems = [];
            selected = {};
            syncHidden();
            renderItems([]);
          }
        }catch(e){
          renderItems([]);
        }
      })
      .fail(function(){
        renderItems([]);
      });
  }

  function triggerAuto(){
    if(!idInput){ return; }
    var postId = parseInt(idInput.value, 10) || 0;
    if(!postId){ 
      lastItems = [];
      selected = {};
      syncHidden();
      renderItems([]); 
      return; 
    }
    fetchItems(postId);
  }

  if(idInput){
    idInput.addEventListener('input', function(){
      clearTimeout(debounceTimer);
      debounceTimer = setTimeout(triggerAuto, 350);
    });
    idInput.addEventListener('change', function(){
      clearTimeout(debounceTimer);
      triggerAuto();
    });
  }

  if(fetchBtn){
    fetchBtn.addEventListener('click', function(){
      clearTimeout(debounceTimer);
      triggerAuto();
    });
  }
});
</script>




<script>
document.addEventListener('DOMContentLoaded', function(){
  var btn = document.getElementById('gac_apply_global_filters');
  if(!btn) return;
  btn.addEventListener('click', function(){
    var status = document.getElementById('filtro-status') ? document.getElementById('filtro-status').value : 'todos';
    var prof   = document.getElementById('filtro-profissional') ? document.getElementById('filtro-profissional').value : 'todos';
    var url = new URL(window.location.href);
    url.searchParams.set('gac_status', status);
    url.searchParams.set('gac_prof', prof);
    window.location.href = url.toString();
  });
});
</script>

<script>
document.addEventListener('DOMContentLoaded', function(){
  var idInput = document.getElementById('id_post');
  var itemInput = document.getElementById('item_post');
  var box = document.getElementById('gac_instruction_items_box');
  var list = document.getElementById('gac_instruction_items_list');
  if(!idInput || !itemInput || !box || !list) return;

  var lastId = null;
  function renderItems(items){
    var box = document.getElementById('gac_instruction_items_box');
    var list = document.getElementById('gac_instruction_items_list');
    if(!box || !list){ return; }

    box.style.display = 'block';
    list.innerHTML = '';

    if(!items || !items.length){
      list.innerHTML = '<div style="grid-column:1/-1; padding:8px; background:#f8f9fa; border:1px dashed #ced4da; border-radius:4px;">Essa instrução não possui itens.</div>';
      return;
    }
    box.style.display = 'block';
    items.forEach(function(it){
      var id = 'gac_item_' + Math.random().toString(16).slice(2);
      var wrap = document.createElement('label');
      wrap.style.display = 'flex';
      wrap.style.gap = '6px';
      wrap.style.alignItems = 'flex-start';
      wrap.style.fontSize = '13px';
      var cb = document.createElement('input');
      cb.type = 'checkbox';
      cb.className = 'gac-item-checkbox';
      cb.style.appearance = 'auto';
      cb.style.webkitAppearance = 'checkbox';
      cb.style.mozAppearance = 'checkbox';
      cb.style.mozAppearance = 'checkbox';
      cb.value = it.label;
      cb.addEventListener('change', function(){
        var checked = Array.from(list.querySelectorAll('input[type="checkbox"]:checked')).map(function(c){ return c.value; });
        if(checked.length){
          itemInput.value = checked.join('; ');
        }
      });
      var span = document.createElement('span');
      span.textContent = it.label;
      wrap.appendChild(cb);
      wrap.appendChild(span);
      list.appendChild(wrap);
    });
  }

  function fetchItems(postId){
    var nonce = document.getElementById('gac_ajax_items_nonce');
    var n = nonce ? nonce.value : '';
    var data = new FormData();
    data.append('action', 'gac_get_instruction_items');
    data.append('post_id', postId);
    data.append('nonce', n);

    fetch(ajaxurl, { method:'POST', credentials:'same-origin', body:data })
      .then(function(r){ return r.json(); })
      .then(function(resp){
        if(resp && resp.success){
          renderItems(resp.data.items || []);
        }else{
          renderItems([]);
        }
      })
      .catch(function(){ renderItems([]); });
  }

  idInput.addEventListener('change', function(){
    var v = (idInput.value || '').trim();
    if(!v || v === lastId) return;
    lastId = v;
    if(!/^\d+$/.test(v)) { renderItems([]); return; }
    fetchItems(v);
  });
});
</script>

<!-- /.tab-content -->
<!-- /.container -->
<!-- /.gac-admin-dashboard-body -->
<!-- /.gac-admin-page-wrapper -->