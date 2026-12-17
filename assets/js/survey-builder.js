/**
 * RIICT Intranet – form builder.
 *
 * Enqueued by riict_enqueue_script(); texts and settings come from PHP
 * (wp_add_inline_script, see includes/assets.php).
 */
function riictAddField(type) {
    const container = document.getElementById('fields-container');
    const fieldId = 'field_' + Date.now();
    
    const types = RIICT_SURVEY_BUILDER_DATA[0];
    const typeLabel = types[type] || type;
    
    const div = document.createElement('div');
    div.className = 'riict-survey-builder-field-item';
    div.dataset.id = fieldId;
    
    div.innerHTML = `
        <input type="hidden" class="riict-survey-builder-field-id" value="${fieldId}">
        <div class="riict-survey-builder-field-header">
            <span class="riict-survey-builder-field-type">${typeLabel}</span>
            <span class="riict-survey-builder-field-label-preview">${RIICT_SURVEY_BUILDER_DATA[1]}</span>
            <button type="button" class="riict-survey-btn riict-survey-btn-small riict-survey-btn-danger" onclick="riictRemoveField(this)">${RIICT_SURVEY_BUILDER_DATA[2]}</button>
        </div>
        <div class="riict-survey-builder-field-body">
            <div class="riict-survey-builder-field-row">
                <label>${RIICT_SURVEY_BUILDER_DATA[3]}</label>
                <select class="riict-survey-builder-field-type-select">
                    ${Object.keys(types).map(key => 
                        `<option value="${key}" ${key === type ? 'selected' : ''}>${types[key]}</option>`
                    ).join('')}
                </select>
            </div>
            <div class="riict-survey-builder-field-row">
                <label>${RIICT_SURVEY_BUILDER_DATA[4]} <span class="riict-survey-required">*</span></label>
                <input type="text" class="riict-survey-builder-field-label" placeholder="${RIICT_SURVEY_BUILDER_DATA[5]}" required>
            </div>
            ${['heading', 'paragraph'].includes(type) ? '' : `
                <div class="riict-survey-builder-field-row">
                    <label>${RIICT_SURVEY_BUILDER_DATA[6]}</label>
                    <input type="text" class="riict-survey-builder-field-help" placeholder="${RIICT_SURVEY_BUILDER_DATA[7]}">
                </div>
                <div class="riict-survey-builder-field-row">
                    <label>${RIICT_SURVEY_BUILDER_DATA[8]}</label>
                    <input type="text" class="riict-survey-builder-field-placeholder" placeholder="${RIICT_SURVEY_BUILDER_DATA[9]}">
                </div>
                <div class="riict-survey-builder-field-row row-inline">
                    <label>
                        <input type="checkbox" class="riict-survey-builder-field-required">
                        ${RIICT_SURVEY_BUILDER_DATA[10]}
                    </label>
                </div>
            `}
            ${['select', 'radio', 'checkbox'].includes(type) ? `
                <div class="riict-survey-builder-field-row full-width">
                    <label>${RIICT_SURVEY_BUILDER_DATA[11]}</label>
                    <textarea class="riict-survey-builder-field-options" rows="3" placeholder="${RIICT_SURVEY_BUILDER_DATA[12]}"></textarea>
                </div>
            ` : ''}
        </div>
    `;
    
    container.appendChild(div);
    riictUpdateFieldCount();
    riictUpdateJson();
}

function riictRemoveField(btn) {
    if (confirm(RIICT_SURVEY_BUILDER_DATA[13])) {
        btn.closest('.riict-survey-builder-field-item').remove();
        riictUpdateFieldCount();
        riictUpdateJson();
    }
}

function riictUpdateFieldCount() {
    const count = document.querySelectorAll('.riict-survey-builder-field-item').length;
    const el = document.getElementById('field-count');
    if (el) el.textContent = '(' + count + ')';
}

function riictUpdateJson() {
    const fields = [];
    document.querySelectorAll('.riict-survey-builder-field-item').forEach(el => {
        const id = el.querySelector('.riict-survey-builder-field-id').value;
        const type = el.querySelector('.riict-survey-builder-field-type-select').value;
        const label = el.querySelector('.riict-survey-builder-field-label').value;
        const help = el.querySelector('.riict-survey-builder-field-help')?.value || '';
        const placeholder = el.querySelector('.riict-survey-builder-field-placeholder')?.value || '';
        const required = el.querySelector('.riict-survey-builder-field-required')?.checked || false;
        
        let options = [];
        const optionsTextarea = el.querySelector('.riict-survey-builder-field-options');
        if (optionsTextarea) {
            options = optionsTextarea.value.split('\n').filter(o => o.trim() !== '');
        }
        
        fields.push({
            id: id,
            type: type,
            label: label,
            help: help,
            placeholder: placeholder,
            required: required,
            options: options
        });
    });
    
    document.getElementById('fields-json').value = JSON.stringify(fields);
}

document.addEventListener('change', function(e) {
    if (e.target.closest('.riict-survey-builder-field-item')) {
        riictUpdateJson();
    }
});

document.addEventListener('input', function(e) {
    if (e.target.closest('.riict-survey-builder-field-item')) {
        if (e.target.classList.contains('riict-survey-builder-field-label')) {
            const preview = e.target.closest('.riict-survey-builder-field-item')
                .querySelector('.riict-survey-builder-field-label-preview');
            preview.textContent = e.target.value || RIICT_SURVEY_BUILDER_DATA[14];
        }
        riictUpdateJson();
    }
});

document.addEventListener('DOMContentLoaded', function() {
    if (!document.getElementById('fields-json')) return; // no form builder on this page
    riictUpdateFieldCount();
    riictUpdateJson();
    
    document.querySelectorAll('.riict-survey-builder-field-item').forEach(el => {
        const labelInput = el.querySelector('.riict-survey-builder-field-label');
        const preview = el.querySelector('.riict-survey-builder-field-label-preview');
        if (labelInput && preview) {
            preview.textContent = labelInput.value || RIICT_SURVEY_BUILDER_DATA[15];
        }
    });
});
