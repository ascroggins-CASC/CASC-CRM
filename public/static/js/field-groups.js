(function () {
    'use strict';
    function existing(slot,key,schema) {
        return schema.fields.find(function(field){
            if(field.fieldTemplate?.group===key && field.fieldTemplate.slot===slot.slot)return true;
            var row=schema.fieldMapping?.rows?.[field.id];
            return (slot.legacyId && field.id===slot.legacyId) || (slot.crm && row?.crm===slot.crm) || (slot.target && row?.target===slot.target);
        });
    }
    function missing(catalog,key,schema) {
        var group=catalog[key];if(!group)return [];
        return group.fields.filter(function(slot){return !existing(slot,key,schema);});
    }
    function build(catalog,key,schema,idFactory,instance,rule) {
        if(!catalog[key])return [];
        var ids=new Map();catalog[key].fields.forEach(function(slot){var present=existing(slot,key,schema);ids.set(slot.id||slot.slot,present?present.id:idFactory());});
        return missing(catalog,key,schema).map(function(slot,index){
            var field=JSON.parse(JSON.stringify(slot));
            ['slot','legacyId','crm','target','allowedTypes'].forEach(function(key){delete field[key];});
            field.id=ids.get(slot.id||slot.slot);field.fieldTemplate={group:key,slot:slot.slot,instance:instance,version:catalog[key].version||1};
            if(index===0)field.startRow=true;
            if(field.showWhen && ids.has(field.showWhen.field))field.showWhen.field=ids.get(field.showWhen.field);
            else if(rule)field.showWhen=Object.assign({},rule);
            if(field.postalLookup)Object.keys(field.postalLookup).forEach(function(key){if(ids.has(field.postalLookup[key]))field.postalLookup[key]=ids.get(field.postalLookup[key]);});
            return field;
        });
    }
    function addresses(schema, labels, catalog) {
        var blocks=new Map();
        Object.keys(labels).forEach(function(key) {
            var prefix=key.split('-')[0]+'_';
            var fields={};
            ['street','line2','city','state','postal','country'].forEach(function(slot) {
                fields[slot]=schema.fields.find(function(field) {
                    if (field.outsideFieldGroup) { return false; }
                    return field.fieldTemplate ? field.fieldTemplate.group===key && field.fieldTemplate.slot===slot : field.id===prefix+slot;
                });
            });
            var members=Object.values(fields).filter(Boolean);
            if(!members.length)return;
            var acceptsSuggestion=function(field){return field && ['text','select'].includes(field.type);};
            var binding=fields.postal?.type==='text' && acceptsSuggestion(fields.city) && acceptsSuggestion(fields.state) &&
                (!fields.country || acceptsSuggestion(fields.country))
                ? {city:fields.city.id,state:fields.state.id,country:fields.country?.id||''}
                : null;
            var block={label:catalog[key]?.label||labels[key],zip:fields.postal,binding:binding};
            members.forEach(function(field){blocks.set(field.id,block);});
        });
        return blocks;
    }
    function groups(schema, labels, catalog) {
        var blocks = addresses(schema, labels, catalog);
        var instances = new Map();
        schema.fields.forEach(function (field) {
            var template = field.fieldTemplate;
            if (field.outsideFieldGroup || !template || blocks.has(field.id)) { return; }
            var group = instances.get(template.instance);
            if (!group) {
                group = {label: catalog[template.group]?.label || 'Field group'};
                instances.set(template.instance, group);
            }
            blocks.set(field.id, group);
        });
        return blocks;
    }
    window.CrmFieldGroups={missing:missing,build:build,addresses:addresses,groups:groups};
})();
