<div class="modal fade" id="finance-payment-read" tabindex="-1" aria-labelledby="finance-payment-read-title">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content appu-document-sheet">
      <div class="modal-header">
        <h2 class="modal-title h5" id="finance-payment-read-title">Consultar cobro o pago</h2>
        <button type="button" class="close" data-bs-dismiss="modal" aria-label="Cerrar">&times;</button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="finance-incoming-navigation-id">
        <input type="hidden" id="finance-outgoing-navigation-id">
        <div class="appu-document-toolbar" role="group" aria-label="Acciones del cobro o pago">
          <span id="finance-payment-read-status" class="appu-document-toolbar__eyebrow" role="status"></span>
          <div class="appu-document-toolbar__actions">
            <span class="d-none" data-record-navigation="incoming_payment" data-record-source="#finance-incoming-navigation-id"></span>
            <span class="d-none" data-record-navigation="outgoing_payment" data-record-source="#finance-outgoing-navigation-id"></span>
            <a id="finance-payment-read-map" class="btn btn-sm btn-light">Ver relaciones</a>
          </div>
        </div>
        <section class="card appu-document-section">
          <div class="card-header"><h3 class="card-title">Datos del documento</h3></div>
          <div class="card-body">
            <dl class="form-row mb-0">
              <div class="col-sm-4"><dt>Fecha</dt><dd data-payment-field="payment_date"></dd></div>
              <div class="col-sm-4"><dt>Importe total</dt><dd data-payment-field="total_amount"></dd></div>
              <div class="col-sm-4"><dt>Medio</dt><dd data-payment-field="payment_method"></dd></div>
              <div class="col-sm-4"><dt>Caja / banco</dt><dd data-payment-field="account_name"></dd></div>
              <div class="col-sm-4"><dt>Referencia</dt><dd data-payment-field="reference"></dd></div>
              <div class="col-sm-4"><dt>Notas</dt><dd data-payment-field="notes"></dd></div>
            </dl>
          </div>
        </section>
        <section class="card appu-document-section">
          <div class="card-header"><h3 class="card-title">Documentos aplicados</h3></div>
          <div class="table-responsive appu-document-grid-wrap" role="region" aria-label="Aplicaciones del cobro o pago" tabindex="0">
            <table class="table appu-document-grid"><thead><tr><th scope="col">Documento</th><th scope="col">Importe aplicado</th><th scope="col">Notas</th></tr></thead><tbody id="finance-payment-read-lines"></tbody></table>
          </div>
        </section>
      </div>
    </div>
  </div>
</div>
