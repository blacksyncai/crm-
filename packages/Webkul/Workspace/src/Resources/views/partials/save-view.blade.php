@if (bouncer()->hasPermission('workspace.smart_views'))
    <div class="ws-modal-backdrop" id="ws-save-view" hidden>
        <form class="ws-modal" style="width: min(420px, 100%);" data-ws-smart-view="{{ $entity }}">
            <div class="ws-modal-head">
                <h2>@lang('workspace::app.leads.save-as')</h2>
                <button type="button" class="ws-btn is-ghost is-icon" data-ws-close>@include('workspace::partials.icon', ['name' => 'x'])</button>
            </div>
            <div class="ws-modal-body">
                <div class="ws-field">
                    <label>@lang('workspace::app.leads.smart-view-name')</label>
                    <input class="ws-input" name="name" required maxlength="100" autofocus>
                </div>
            </div>
            <div class="ws-modal-foot">
                <button type="button" class="ws-btn" data-ws-close>@lang('workspace::app.common.cancel')</button>
                <button type="submit" class="ws-btn is-primary">@lang('workspace::app.common.save')</button>
            </div>
        </form>
    </div>
@endif
