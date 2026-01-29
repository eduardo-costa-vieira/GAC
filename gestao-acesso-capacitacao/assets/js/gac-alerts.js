jQuery(function($){
  function dismissAlert($card){
    var alertId = $card.data('gac-alert');
    if(!alertId){ return; }
    $.post(gacAlerts.ajaxUrl, {
      action: gacAlerts.action,
      nonce: gacAlerts.nonce,
      alert_id: alertId
    }).always(function(){
      $card.slideUp(150, function(){ $(this).remove(); });
    });
  }

  $(document).on('click', '.gac-dismiss-alert', function(e){
    e.preventDefault();
    var $card = $(this).closest('[data-gac-alert]');
    dismissAlert($card);
  });

  // Polling: fetch new alerts periodically (so user receives even if already logged in).
  function pollAlerts(){
    if(typeof gacAlerts === 'undefined' || !gacAlerts.fetchAction){ return; }
    $.post(gacAlerts.ajaxUrl, {
      action: gacAlerts.fetchAction,
      nonce: gacAlerts.fetchNonce
    }).done(function(resp){
      if(resp && resp.success && resp.data && typeof resp.data.html === 'string'){
        var $new = $(resp.data.html);
        var $container = $('#gac-alerts-container');
        if($container.length){
          $container.replaceWith($new);
        }
      }
    });
  }
  setInterval(pollAlerts, 60000);

  // Audience toggle and multi-select search (Gestor).
  function setAudience(val){
    var $teamWrap = $('#gac-alert-team-wrap');
    var $teamSel  = $('#gac_alert_team');
    var $manyWrap = $('#gac-alert-many-wrap');
    var $search   = $('#gac_alert_user_search');

    if(val==='team'){
      if($teamWrap.length){ $teamWrap.show(); }
      if($teamSel.length){ $teamSel.prop('disabled', false); }
      if($manyWrap.length){ $manyWrap.hide(); }
      if($search.length){ $search.prop('disabled', true); }
    } else if(val==='many'){
      if($teamWrap.length){ $teamWrap.hide(); }
      if($teamSel.length){ $teamSel.prop('disabled', true); }
      if($manyWrap.length){ $manyWrap.show(); }
      if($search.length){ $search.prop('disabled', false); }
    } else {
      if($teamWrap.length){ $teamWrap.hide(); }
      if($teamSel.length){ $teamSel.prop('disabled', true); }
      if($manyWrap.length){ $manyWrap.hide(); }
      if($search.length){ $search.prop('disabled', true); }
    }
  }

  $(document).on('change', 'input[name="gac_alert_audience_choice"]', function(){
    setAudience($(this).val());
  });

  // init on load (only if radios exist on page)
  var initial = $('input[name="gac_alert_audience_choice"]:checked').val();
  if(initial){
    setAudience(initial);
  }

  var searchTimer = null;

  function renderResults(items){
    var $box = $('#gac_alert_user_results');
    if(!$box.length){ return; }
    if(!items || !items.length){
      $box.hide().empty();
      return;
    }
    var html = '';
    items.forEach(function(it){
      html += '<div class="gac-user-pick" data-id="'+it.id+'" style="padding:8px 10px;cursor:pointer;border-bottom:1px solid rgba(0,0,0,0.06);">'
           + $('<div>').text(it.label).html()
           + '</div>';
    });
    $box.html(html).show();
  }

  function addSelected(id,label){
    id = parseInt(id,10);
    if(!id){ return; }
    var $selected = $('#gac_alert_user_selected');
    if(!$selected.length){ return; }
    if($selected.find('[data-id="'+id+'"]').length){ return; }

    var chip = '<span data-id="'+id+'" style="display:inline-flex;align-items:center;gap:6px;padding:6px 10px;border:1px solid rgba(0,0,0,0.12);border-radius:999px;background:#fff;">'
             + '<span>'+ $('<span>').text(label).html() +'</span>'
             + '<button type="button" class="gac-user-remove" data-id="'+id+'" style="border:none;background:transparent;cursor:pointer;">×</button>'
             + '<input type="hidden" name="gac_alert_users[]" value="'+id+'"/>'
             + '</span>';

    $selected.append(chip);
  }

  $(document).on('click', '.gac-user-pick', function(){
    addSelected($(this).data('id'), $(this).text());
    $('#gac_alert_user_results').hide().empty();
    $('#gac_alert_user_search').val('');
  });

  $(document).on('click', '.gac-user-remove', function(){
    var id = $(this).data('id');
    $('#gac_alert_user_selected').find('[data-id="'+id+'"]').remove();
  });

  $(document).on('keyup', '#gac_alert_user_search', function(){
    var q = ($(this).val() || '').trim();
    clearTimeout(searchTimer);
    searchTimer = setTimeout(function(){
      if(q.length < 2){
        renderResults([]);
        return;
      }
      if(typeof gacAlerts === 'undefined' || !gacAlerts.searchAction){
        return;
      }
      $.post(gacAlerts.ajaxUrl, {
        action: gacAlerts.searchAction,
        nonce: gacAlerts.searchNonce,
        q: q
      }).done(function(resp){
        if(resp && resp.success && resp.data && resp.data.items){
          renderResults(resp.data.items);
        } else {
          renderResults([]);
        }
      }).fail(function(){
        renderResults([]);
      });
    }, 250);
  });

  // Recurrence UI toggles.
  function setRecurrence(val){
    $('#gac-recurrence-weekly').hide();
    $('#gac-recurrence-monthly-dom').hide();
    $('#gac-recurrence-monthly-nth').hide();
    if(val==='weekly'){ $('#gac-recurrence-weekly').show(); }
    if(val==='monthly_dom'){ $('#gac-recurrence-monthly-dom').show(); }
    if(val==='monthly_nth'){ $('#gac-recurrence-monthly-nth').show(); }
  }
  $(document).on('change', '#gac_recurrence_type', function(){
    setRecurrence($(this).val());
  });
  if($('#gac_recurrence_type').length){
    setRecurrence($('#gac_recurrence_type').val() || 'none');
  }

});
