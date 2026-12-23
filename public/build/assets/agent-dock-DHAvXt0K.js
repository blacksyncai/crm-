var cn=Object.defineProperty;var ln=(t,a,i)=>a in t?cn(t,a,{enumerable:!0,configurable:!0,writable:!0,value:i}):t[a]=i;var se=(t,a,i)=>ln(t,typeof a!="symbol"?a+"":a,i);import{r as u,j as n,c as un}from"./index-Bk8vT4bD.js";import{u as hn,A as dn,m as Tt,a as fn,b as ut}from"./arrow-up-CPkB0FwZ.js";import{S as pn}from"./sparkles-CvoYp9px.js";import{c as Ue,X as Kt,C as xt,M as mn}from"./x-iMidCKxc.js";import"./_commonjsHelpers-CqkleIqs.js";const $t={name:"copy",size:24,node:[["rect",{width:"14",height:"14",x:"8",y:"8",rx:"2",ry:"2",key:"17jyea"}],["path",{d:"M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2",key:"zix9uf"}]]};$t.node;const gn=Ue($t),Xt={name:"mic-off",size:24,node:[["path",{d:"M12 19v3",key:"npa21l"}],["path",{d:"M15 9.34V5a3 3 0 0 0-5.68-1.33",key:"1gzdoj"}],["path",{d:"M16.95 16.95A7 7 0 0 1 5 12v-2",key:"cqa7eg"}],["path",{d:"M18.89 13.23A7 7 0 0 0 19 12v-2",key:"16hl24"}],["path",{d:"m2 2 20 20",key:"1ooewy"}],["path",{d:"M9 9v3a3 3 0 0 0 5.12 2.12",key:"r2i35w"}]]};Xt.node;const yn=Ue(Xt),Jt={name:"mic",size:24,node:[["path",{d:"M12 19v3",key:"npa21l"}],["path",{d:"M19 10v2a7 7 0 0 1-14 0v-2",key:"1vc78b"}],["rect",{x:"9",y:"2",width:"6",height:"13",rx:"3",key:"s6n7sd"}]]};Jt.node;const xn=Ue(Jt),Vt={name:"square-check-big",size:24,node:[["path",{d:"M21 10.656V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h12.344",key:"2acyp4"}],["path",{d:"m9 11 3 3L22 4",key:"1pflzl"}]],aliases:["check-square"]};Vt.node;const wn=Ue(Vt),Qt={name:"square",size:24,node:[["rect",{width:"18",height:"18",x:"3",y:"3",rx:"2",key:"afitv7"}]]};Qt.node;const Rt=Ue(Qt),Zt={name:"volume-2",size:24,node:[["path",{d:"M11 4.702a.705.705 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.705.705 0 0 0 11 19.298z",key:"uqj9uw"}],["path",{d:"M16 9a5 5 0 0 1 0 6",key:"1q6k2b"}],["path",{d:"M19.364 18.364a9 9 0 0 0 0-12.728",key:"ijwkga"}]]};Zt.node;const bn=Ue(Zt),en={name:"volume-x",size:24,node:[["path",{d:"M11 4.702a.7.7 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.7.7 0 0 0 11 19.298z",key:"1p7khw"}],["path",{d:"m16.5 14.5 5-5",key:"cul3yw"}],["path",{d:"m16.5 9.5 5 5",key:"1akey5"}]]};en.node;const vn=Ue(en);function tn(t){let a=t;return()=>{a=a+1831565813|0;let i=Math.imul(a^a>>>15,1|a);return i=i+Math.imul(i^i>>>7,61|i)^i,((i^i>>>14)>>>0)/4294967296}}const Sn=t=>Math.min(1,Math.max(0,t));function wt(t,a,i){const l=Sn((i-t)/(a-t));return l*l*(3-2*l)}function ht(t,a,i){const l=Math.max(i-Math.abs(t-a),0)/i;return Math.max(t,a)+l*l*i*.25}function nn(t){const a=Math.hypot(t[0],t[1],t[2])||1;return[t[0]/a,t[1]/a,t[2]/a]}function an(t,a){const i=new Float32Array(t*3),l=new Float32Array(t*3);for(let h=0;h<t;h++){const[x,y]=a(h);i.set(x,h*3),l.set(y,h*3)}return{pos:i,nor:l}}const dt=1,kn=-1.1,rt=.05,bt=.16,at=-.1;function Ve(t){const a=(t-.5)/.5;let i=0,l=0;if(Math.abs(a)<1){const y=Math.sqrt(1-a*a);i=.37*y*(1+.3*a),l=.42*y*(1+.2*a)}let h=0,x=0;if(t<.3){const y=bt+(at-t)*1.9;h=-ht(-ht(bt,y,.16),-1,.3),x=bt+.14*wt(at,at-.5,t)}return{rx:ht(i,h,.03),rz:ht(l,x,.03),cz:-.03+.07*wt(-.1,.25,t),n:2+.6*wt(at-.05,at-.55,t)}}function st(t,a){const{rx:i,rz:l,cz:h,n:x}=Ve(t),y=Math.cos(a),c=Math.sin(a),j=2/x;return[i*Math.sign(y)*Math.abs(y)**j,t,h+l*Math.sign(c)*Math.abs(c)**j]}function jn(t){const a=tn(7),i=600,l=(dt-kn)/i,h=new Float32Array(i);let x=0;for(let c=0;c<i;c++){const j=Ve(dt-c*l),R=Ve(dt-(c+1)*l),b=j.rx+j.rz+R.rx+R.rz,w=Math.hypot(l,(R.rx+R.rz-j.rx-j.rz)/2);x+=b*w,h[c]=x}const y=.004;return an(t,()=>{const c=a()*x;let j=0,R=i-1;for(;j<R;){const O=j+R>>1;h[O]<c?j=O+1:R=O}const b=dt-(j+a())*l,{rx:w,rz:L}=Ve(b),m=Math.max(w,L)||1;let d=0;for(let O=0;O<12;O++){d=a()*Math.PI*2;const Y=Math.hypot(w*Math.sin(d),L*Math.cos(d));if(a()*m<=Y)break}const H=st(b,d),A=st(b,d+y),E=st(b,d-y),C=st(b+y,d),D=st(b-y,d),$=[A[0]-E[0],A[1]-E[1],A[2]-E[2]],F=[C[0]-D[0],C[1]-D[1],C[2]-D[2]];let V=nn([$[1]*F[2]-$[2]*F[1],$[2]*F[0]-$[0]*F[2],$[0]*F[1]-$[1]*F[0]]);return H[0]*V[0]+(Math.max(0,b-.5)+.05)*V[1]+(H[2]-Ve(b).cz)*V[2]<0&&(V=[-V[0],-V[1],-V[2]]),H[1]+=rt,[H,V]})}const Me={x:.15,y:rt+.47,halfWidth:.066,halfHeight:.02};function An(t){const a=tn(83);return an(t,i=>{const l=i%2===0?1:-1;let h=0,x=0;do h=a()*2-1,x=a()*2-1;while(Math.abs(x)>(1-h*h)**.7);const y=l*(Me.x+h*Me.halfWidth),c=Me.y+x*Me.halfHeight+.012*h,{rx:j,rz:R,cz:b,n:w}=Ve(c-rt),m=(1-Math.min(.999,Math.abs(y)/j)**w)**(1/w),d=b+R*m+.006;return[[y,c,d],nn([y/(j*j),0,R*m/(R*R)])]})}const En=-.72,Tn=1,Rn=`
attribute vec3 aPos;
attribute vec3 aNor;
attribute vec3 aSeed;
attribute float aKind;  // 0: the surface. 1: an eye. 2: a halo ring. 3: an arm. 4: a hand.
attribute vec3 aArm;    // limbs only. x: how far along (0 shoulder..1 hand, or along a line/ring), y: around or across, z: which arm (0 right, 1 left)

uniform vec2 uCenter;
uniform vec2 uScale;
uniform float uSize;
uniform float uTime;

uniform vec2 uBody;     // yaw, pitch of the whole figure
uniform vec2 uHead;     // extra yaw, pitch of the head, bending at the neck
uniform float uRoll;    // sideways tilt of the head, bending at the neck
uniform vec3 uPointer;  // xy: where it is, in shape units; z: presence 0..1
uniform vec2 uRipple;   // seconds since it started, strength

uniform float uListen;
uniform float uThink;
uniform float uGrid;
uniform float uRows;
uniform float uBars;
uniform float uVoice;
uniform float uEyes;
uniform float uHalo;
uniform float uHaloStyle;   // which ring: see the HALO block
uniform float uSpeak;
uniform float uGlitch;
uniform float uSleep;
uniform float uShed;
uniform float uLevel;   // how loud the microphone is right now, 0..1
uniform vec2 uMouth;    // x: how open, 0..1, or below 0 when nothing drives it; y: width, 1 = neutral

uniform vec4 uArmA0;    // hand x, hand y, reach, bend
uniform vec4 uArmA1;
uniform vec4 uArmB0;    // line end x, line end y, line, ring
uniform vec4 uArmB1;
uniform vec4 uArmC0;    // dust, warm, occlude, -
uniform vec4 uArmC1;
uniform vec4 uRect0;    // the rectangle a ring goes round: left, top, right, bottom (y up)
uniform vec4 uRect1;
uniform vec4 uOcc;      // the rectangle the figure stands behind, same order
uniform vec2 uOccOn;    // x: how hidden the bust is inside it, y: the band limbs show in
uniform vec4 uHug;      // the rectangle the body pours itself round: left, top, right, bottom (y up)
uniform vec3 uHugOn;    // x: how far round the frame has grown, y: the scan line across it, z: the scan line's height
uniform vec3 uHugFlow;  // x: how much the frame is moving, 0 still..1 flowing; y: how far it has flowed; z: its corner radius
uniform float uPx;      // one CSS pixel, in shape units
uniform float uDpr;
uniform float uDensity; // light per grain; less when the figure is drawn small

varying float vAlpha;
varying vec3 vColor;

const float CAMERA = 5.0;
const float CHIN = ${rt.toFixed(3)};
const float HUG_CUT = ${En.toFixed(3)};
const float HUG_SINK = 0.3;
uniform float uHugGain;
const vec2 EYE = vec2(${Me.x.toFixed(3)}, ${Me.y.toFixed(3)});
const vec2 EYE_HALF = vec2(${Me.halfWidth.toFixed(3)}, ${Me.halfHeight.toFixed(3)});

float hash(float n) {
  return fract(sin(n * 12.9898) * 43758.5453);
}

vec2 roundRect(float s, vec4 r, float k) {
  vec2 c = vec2(r.x + r.z, r.y + r.w) * 0.5;
  vec2 h = max(vec2(r.z - r.x, r.y - r.w) * 0.5, vec2(0.0001));
  k = min(k, min(h.x, h.y));
  float sx = h.x - k;
  float sy = h.y - k;
  float arc = 1.5708 * k;
  float total = 4.0 * sx + 4.0 * sy + 4.0 * arc;
  float d = fract(s) * total;
  float e1 = sy;
  float e2 = e1 + arc;
  float e3 = e2 + 2.0 * sx;
  float e4 = e3 + arc;
  float e5 = e4 + 2.0 * sy;
  float e6 = e5 + arc;
  float e7 = e6 + 2.0 * sx;
  float e8 = e7 + arc;
  vec2 q = vec2(-h.x, -sy + d - e8);
  if (d < e1) q = vec2(-h.x, d);
  else if (d < e2) q = vec2(-sx, sy) + k * vec2(cos(3.1416 - (d - e1) / k), sin(3.1416 - (d - e1) / k));
  else if (d < e3) q = vec2(-sx + d - e2, h.y);
  else if (d < e4) q = vec2(sx, sy) + k * vec2(cos(1.5708 - (d - e3) / k), sin(1.5708 - (d - e3) / k));
  else if (d < e5) q = vec2(h.x, sy - (d - e4));
  else if (d < e6) q = vec2(sx, -sy) + k * vec2(cos(-(d - e5) / k), sin(-(d - e5) / k));
  else if (d < e7) q = vec2(sx - (d - e6), -h.y);
  else if (d < e8) q = vec2(-sx, -sy) + k * vec2(cos(-1.5708 - (d - e7) / k), sin(-1.5708 - (d - e7) / k));
  return c + q;
}

vec3 turn(vec3 v, vec2 by) {
  float cy = cos(by.x);
  float sy = sin(by.x);
  float cp = cos(by.y);
  float sp = sin(by.y);
  vec3 a = vec3(cy * v.x + sy * v.z, v.y, -sy * v.x + cy * v.z);
  return vec3(a.x, cp * a.y - sp * a.z, sp * a.y + cp * a.z);
}

void main() {
  vec3 n0 = normalize(aNor + 0.0001);

  float surface = 1.0 - step(0.5, aKind);
  float isEye = step(0.5, aKind) * (1.0 - step(1.5, aKind));
  float isRing = step(1.5, aKind) * (1.0 - step(2.5, aKind));
  float isTube = step(2.5, aKind) * (1.0 - step(3.5, aKind));
  float isHand = step(3.5, aKind);
  float isLimb = isTube + isHand;

  float hy = aPos.y - CHIN;                    // height above the chin
  float head = smoothstep(0.08, 0.26, hy);     // 1 on the head, 0 on the body
  float front = smoothstep(0.0, 0.6, n0.z);    // 1 on the side that faces out
  float around = atan(aPos.x, aPos.z);         // angle about the spine

  float glow = 0.0;
  float lift = 0.0;

  glow += uListen * head * front * 0.16;

  float reach = distance(aPos, vec3(0.0, CHIN + 0.5, 0.35));
  float ring = exp(-pow((reach - uRipple.x * 1.7) * 8.0, 2.0)) * exp(-uRipple.x * 2.2) * uRipple.y;
  glow += ring * 0.8;
  lift += ring * 0.05;

  float band = floor(hy * 10.0);
  float speed = (hash(band) - 0.5) * 5.0;
  float streak = pow(0.5 + 0.5 * sin(around * 2.0 + uTime * speed + hash(band + 7.0) * 6.283), 5.0);
  float climb = pow(0.5 + 0.5 * sin(aPos.y * 7.0 - uTime * 4.5), 10.0);
  glow += uThink * mix(climb * 0.55, streak * 1.1, head);
  lift += uThink * head * streak * 0.035 * (0.5 + aSeed.z);

  float lat = smoothstep(0.9, 1.0, abs(sin(hy * 22.0)));
  float lon = smoothstep(0.9, 1.0, abs(sin(around * 4.0 + uTime * 0.5)));
  glow += uGrid * max(lat, lon) * mix(0.35, 1.0, head) * 0.9;

  float row = floor(aPos.y * 14.0);
  float inked = step(fract(aPos.y * 14.0), 0.3) * step(0.12, hash(row + 3.0));
  float belowChin = CHIN - aPos.y;
  float pageHalf = max(
    0.4 * smoothstep(0.1, -0.05, belowChin),
    clamp(0.16 + (belowChin - 0.1) * 1.9, 0.2, 1.0)
  );
  float across = mix(aPos.x / (pageHalf * 1.8), around / 3.7, head) + 0.5;
  float text = inked * step(0.0, across) * step(across, 0.7 + 0.3 * hash(row));
  float page = mix(front, smoothstep(-0.45, 0.0, n0.z), head);
  float pass = min(fract(uTime * 0.28) / 0.6, 1.0);
  float beamY = 1.15 - pass * 2.4;
  float beam = exp(-pow((aPos.y - beamY) * 14.0, 2.0));
  float ink = mix(0.62, 0.34, head);
  glow += uRows * page * (text * smoothstep(beamY, beamY + 0.05, aPos.y) * ink + beam * 0.5);

  float cell = aPos.x * 8.0 + 0.5;
  float level = -1.0 + (0.45 + 0.55 * (0.5 + 0.5 * sin(uTime * 1.6 + hash(floor(cell)) * 6.283))) * 2.0;
  float inColumn = step(0.18, fract(cell));
  float cap = exp(-pow((aPos.y - level) * 18.0, 2.0));
  glow += uBars * front * inColumn * (step(aPos.y, level) * 0.4 + cap * 0.9);

  float heard = distance(vec3(abs(aPos.x), aPos.yz), vec3(0.34, CHIN + 0.5, 0.0));
  float spread = pow(0.5 + 0.5 * sin(heard * 26.0 - uTime * 6.0), 4.0) * exp(-heard * 0.9);
  float entry = exp(-heard * heard * 40.0);
  glow += uVoice * (spread * (1.1 + uLevel * 1.5) + entry * (0.4 + uLevel * 0.9));
  lift += uVoice * spread * uLevel * 0.08;

  float blinkAt = fract(uTime * 0.23);
  float shut = smoothstep(0.0, 0.03, blinkAt) * (1.0 - smoothstep(0.03, 0.09, blinkAt));
  float open = uEyes * (1.0 - 0.93 * shut);
  float stop = floor(fract(uTime * 0.42) * 5.0) / 4.0;
  float gaze = (stop - 0.5) * 0.05 * uEyes;
  vec3 home = aPos;
  if (isEye > 0.5) {
    home.y = EYE.y + (home.y - EYE.y) * open;
    home.x += gaze;
  }
  float eyeSide = sign(aPos.x - gaze + 0.0001);
  vec2 fromEye = vec2(abs(aPos.x - gaze) - EYE.x, aPos.y - EYE.y);
  vec2 eyeSq = EYE_HALF * EYE_HALF;
  float halo = exp(-(fromEye.x * fromEye.x / (3.2 * eyeSq.x) + fromEye.y * fromEye.y / (10.0 * eyeSq.y)));
  float drawn = open * exp(-(fromEye.x * fromEye.x / (2.0 * eyeSq.x) + fromEye.y * fromEye.y / (4.4 * eyeSq.y))) * front * head * surface;
  float lineX = clamp(fromEye.x, -EYE_HALF.x * 0.8, EYE_HALF.x * 0.8);
  float outer = smoothstep(EYE.x - 1.7 * EYE_HALF.x, EYE.x - 0.9 * EYE_HALF.x, abs(aPos.x - gaze));
  float bridge = exp(-(aPos.x * aPos.x / (0.5 * EYE.x * EYE.x) + fromEye.y * fromEye.y / (14.0 * eyeSq.y)));
  home.x += eyeSide * (lineX - fromEye.x) * drawn * 0.55 * outer;
  home.y -= fromEye.y * drawn * 0.55 * outer;
  glow += drawn * 0.7 + open * (halo * 0.45 + bridge * 0.22) * front * head * surface;
  lift -= open * halo * outer * front * head * 0.03;
  vec2 inEye = vec2(abs(aPos.x) - EYE.x, aPos.y - EYE.y) / EYE_HALF;
  float core = exp(-(inEye.x * inEye.x * 1.1 + inEye.y * inEye.y * 2.6));

  float spoken = step(0.0, uMouth.x);
  float babble = abs(sin(uTime * 7.0) * sin(uTime * 2.3 + 1.0)) * (0.6 + 0.4 * sin(uTime * 13.0));
  float mouthHalf = mix(0.21, 0.085 * mix(1.0, uMouth.y, 0.35), spoken);
  float mouthX = aPos.x / mouthHalf;
  float lips = max(0.0, 1.0 - abs(mouthX));
  float waveform = (0.01 + 0.075 * babble * abs(sin(aPos.x * 46.0 + uTime * 9.0))) * lips;
  float slit = (0.005 + 0.024 * max(uMouth.x, 0.0)) * max(0.0, 1.0 - mouthX * mouthX);
  float wave = mix(waveform, slit, spoken);
  float mouthY = abs(aPos.y - (CHIN + 0.3));
  glow += uSpeak * step(mouthY, wave) * front * surface * mix(1.3, 0.6, spoken);

  float slice = floor(aPos.y * 16.0);
  float beat = floor(uTime * 7.0);
  float slip = (hash(slice + beat * 1.7) - 0.5) * step(0.72, hash(slice * 3.1 + beat));
  home.x += uGlitch * slip * 0.22 * surface;
  glow += uGlitch * abs(slip) * 0.9;

  home *= 1.0 + uSleep * 0.012 * sin(uTime * 1.2);

  float leaving = uShed * step(aSeed.x, 0.32) * head * surface * smoothstep(0.1, 0.3, abs(aPos.x));
  float trip = fract(uTime * 0.25 + aSeed.y);
  home += leaving * 0.9 * vec3(
    sign(aPos.x) * trip * (0.5 + aSeed.z),
    trip * trip * 0.35 + (aSeed.z - 0.5) * trip * 0.3,
    (aSeed.x - 0.16) * trip
  );
  glow += leaving * (1.0 - trip) * 0.6;
  float fade = 1.0 - leaving * trip;

  float isDisc = step(0.5, uHaloStyle) * step(uHaloStyle, 1.5);
  float isComet = step(1.5, uHaloStyle) * step(uHaloStyle, 2.5);
  float isCrown = step(2.5, uHaloStyle);
  float ringTip = 0.22 - 0.02 * isDisc - 0.14 * isCrown;
  float ringSwing = uTime * (0.45 - 0.15 * isDisc - 0.2 * isComet - 0.15 * isCrown);
  vec3 ringAxis = vec3(sin(ringTip) * cos(ringSwing), cos(ringTip), sin(ringTip) * sin(ringSwing));
  vec3 ringU = normalize(cross(vec3(0.0, 1.0, 0.0), ringAxis));
  vec3 ringV = cross(ringAxis, ringU);
  vec3 ringC = vec3(0.0, CHIN + 1.17 + 0.04 * isDisc + 0.03 * isCrown + 0.015 * sin(uTime * 0.9), 0.0);
  float ringR = uHalo * (0.42 + 0.08 * isDisc - 0.15 * isCrown);
  float ringHalf = 0.016 + 0.08 * isDisc - 0.004 * isCrown;   // half the band's width
  float cometSpeed = 0.32;

  vec3 fromRing = aPos - ringC;
  float off = dot(fromRing, ringAxis);
  vec3 inPlane = fromRing - off * ringAxis;
  float gap = max(abs(length(inPlane) - ringR) - ringHalf, 0.0);
  float shine = exp(-(gap * gap + off * off) / 0.03);
  float castTail = pow(fract(atan(dot(inPlane, ringV), dot(inPlane, ringU)) / 6.283 - uTime * cometSpeed), 2.5);
  glow += uHalo * surface * shine * mix(0.45, 1.3 * castTail, isComet);

  float trail = 0.0;
  if (isRing > 0.5) {
    float angle = aSeed.x * 6.283;
    float across = aSeed.y * 2.0 - 1.0;              // -1 inner edge, 1 outer
    float run = fract(aSeed.x - uTime * cometSpeed);
    float tail = pow(run, 2.5);
    float width = ringHalf * mix(1.0, (0.25 + 1.5 * tail) * sqrt(smoothstep(1.0, 0.965, run)), isComet);
    float radius = ringR + uHalo * across * width;
    home = ringC
      + radius * (cos(angle) * ringU + sin(angle) * ringV)
      + ringAxis * (aSeed.z - 0.5) * 0.008;

    float body = 1.0 - across * across;
    float band = body * (0.7 + 0.2 * sin(angle - uTime * 1.1));
    float groove = smoothstep(-0.2, 0.3, sin(across * 11.0 + 1.0));
    float disc = (0.05 + 0.17 * groove) * (1.0 - 0.45 * aSeed.y) * smoothstep(1.0, 0.8, abs(across));
    float comet = body * (0.04 + 1.5 * tail);
    float crown = body * (0.8 + 0.15 * sin(uTime * 1.6));
    trail = uHalo * mix(mix(mix(band, disc, isDisc), comet, isComet), crown, isCrown);

    vec2 inHead = vec2(home.x / 0.48, (home.y - CHIN - 0.52) / 0.56);
    float hidden = smoothstep(0.02, -0.06, home.z) * smoothstep(1.0, 0.86, dot(inHead, inHead));
    trail *= (1.0 - hidden) * mix(0.55, 1.0, smoothstep(-0.3, 0.2, home.z));
  }

  float side = aArm.z;
  float sx = 1.0 - 2.0 * side;
  vec4 armA = mix(uArmA0, uArmA1, side);
  vec4 armB = mix(uArmB0, uArmB1, side);
  vec4 armC = mix(uArmC0, uArmC1, side);
  vec4 armR = mix(uRect0, uRect1, side);
  vec2 shoulder = turn(vec3(sx * 0.8, CHIN - 0.66, 0.0), uBody).xy;
  vec2 restHand = shoulder + vec2(sx * 0.12, -1.1);
  vec2 hand = mix(restHand, armA.xy, armA.z);
  vec2 limb = hand - shoulder;
  float reachLen = max(length(limb), 0.0001);
  vec2 outward = vec2(-limb.y, limb.x) / reachLen * sx;
  vec2 elbow = (shoulder + hand) * 0.5 + outward * mix(0.06, armA.w, armA.z) * reachLen;
  float along = aArm.x;
  vec2 spine = mix(mix(shoulder, elbow, along), mix(elbow, hand, along), along);
  vec2 heading = normalize(mix(elbow - shoulder, hand - elbow, along) + 0.00001);
  vec2 sideways = vec2(-heading.y, heading.x);
  float phi = aArm.y * 6.283;
  float girth = mix(0.075, 0.05, along);
  vec3 tubeP = vec3(spine + sideways * cos(phi) * girth, 0.05 + sin(phi) * girth);
  vec3 tubeN = vec3(sideways * cos(phi), sin(phi));

  vec3 knotDir = normalize(aSeed - 0.5 + 0.0001);
  vec3 knot = knotDir * 0.05 * pow(aArm.y, 0.33);
  vec2 handP = hand + knot.xy;
  float dusty = step(0.45, aSeed.x) * armC.x;
  float lineW = smoothstep(along * 0.5, along * 0.5 + 0.5, armB.z) * (1.0 - dusty);
  vec2 run = armB.xy - hand;
  vec2 runN = vec2(-run.y, run.x) / max(length(run), 0.0001);
  float glowGrain = step(aSeed.z, 0.25);
  vec2 lineP = hand + run * along + runN * (aArm.y - 0.5) * uPx * mix(2.2, 16.0, glowGrain);
  float ringW = smoothstep(along * 0.6, along * 0.6 + 0.4, armB.w);
  vec2 ringP = roundRect(along + 0.01 * sin(uTime * 0.6), armR, 10.0 * uPx)
    + (vec2(aArm.y, aSeed.z) - 0.5) * uPx * 4.0;
  float age = fract(uTime * 1.3 + aSeed.y * 5.0);
  vec2 puff = (vec2(aSeed.z, aArm.y) - 0.5) * 2.0;
  vec2 dustP = hand + (puff * 14.0 + vec2(-22.0, 12.0) * age) * age * uPx;
  vec2 extP = mix(mix(handP, lineP, lineW), ringP, ringW);
  extP = mix(extP, dustP, dusty);

  vec3 drift = vec3(
    sin(uTime * (0.5 + aSeed.x) + aSeed.y * 6.283),
    cos(uTime * (0.4 + aSeed.y) + aSeed.z * 6.283),
    sin(uTime * (0.45 + aSeed.z) + aSeed.x * 6.283)
  );
  vec3 p = home + (drift * 0.007 + n0 * lift) * surface;

  float bend = smoothstep(-0.05, 0.3, hy);
  vec3 pivot = vec3(0.0, CHIN + 0.02, 0.0);
  p = turn(p - pivot, uHead * bend);
  vec3 n = turn(n0, uHead * bend);
  float cr = cos(uRoll * bend);
  float sr = sin(uRoll * bend);
  p = vec3(cr * p.x - sr * p.y, sr * p.x + cr * p.y, p.z) + pivot;
  n = vec3(cr * n.x - sr * n.y, sr * n.x + cr * n.y, n.z);
  p = turn(p, uBody);
  n = turn(n, uBody);

  vec3 limbP = mix(tubeP + vec3(drift.xy * 0.004, 0.0), vec3(extP, knot.z * (1.0 - max(lineW, ringW))), isHand) + aPos;
  p = mix(p, limbP, isLimb);
  n = mix(n, mix(tubeN, knotDir, isHand), isLimb);

  const float FILLET_X = 0.4;
  const float FILLET_Y = 0.26;
  const float BUST_HALF = 1.1;
  float filletU = clamp(1.0 - (p.y - HUG_CUT) / FILLET_Y, 0.0, 1.0);
  float flare = FILLET_X * (1.0 - sqrt(1.0 - filletU * filletU));
  p.x *= 1.0 + flare / BUST_HALF * surface * (1.0 - isLimb) * uHugOn.x;

  float persp = CAMERA / (CAMERA - p.z);
  vec2 screen = p.xy * persp;

  float hugPick = fract(aSeed.x * 17.3 + aSeed.y * 5.1);
  float hugGrain = surface * max(step(aPos.y, HUG_CUT - HUG_SINK), step(hugPick, 0.26));
  vec2 hugMid = vec2(uHug.x + uHug.z, uHug.y + uHug.w) * 0.5;
  vec2 hugHalf = max(vec2(uHug.z - uHug.x, uHug.y - uHug.w) * 0.5, vec2(0.0001));
  float hugK = min(uHugFlow.z, min(hugHalf.x, hugHalf.y));
  float hugPer = 4.0 * (hugHalf.x - hugK) + 4.0 * (hugHalf.y - hugK) + 6.2832 * hugK;
  float hugTop = ((hugHalf.y - hugK) + 1.5708 * hugK + (hugHalf.x - hugK)) / hugPer;
  float hugTurn = fract(aSeed.y * 3.7 + aSeed.z);
  float hugGo = clamp(uHugOn.x * 1.6 - hugTurn * 0.6, 0.0, 1.0);
  float hugSide = mix(-1.0, 1.0, step(0.0, aPos.x));
  float hugFrom = clamp(abs(aPos.x) / (hugPer * 0.5), 0.0, 1.0);
  float hugTo = fract(abs(aSeed.x - 0.5) * 2.0 + uHugFlow.y * 0.016);
  float hugFar = mix(hugFrom, hugTo, smoothstep(0.25, 1.0, hugGo));
  float hugW = hugGrain * smoothstep(0.0, 0.3, hugGo);
  float hugSoft = step(aSeed.z, 0.4);
  vec2 hugJit = vec2(sin(aSeed.y * 91.7), cos(aSeed.y * 57.3)) * fract(aSeed.z * 7.31);
  vec2 hugP = roundRect(hugTop + hugSide * hugFar * 0.5, uHug, uHugFlow.z);
  vec2 hugQ = (hugP - hugMid) / hugHalf;
  float hugUpright = step(abs(hugQ.y), abs(hugQ.x));
  vec2 hugIn = -mix(vec2(0.0, sign(hugQ.y)), vec2(sign(hugQ.x), 0.0), hugUpright);
  hugIn *= mix(1.0, 0.0, (1.0 - hugUpright) * step(0.0, hugQ.y));
  float hugDeep = fract(aSeed.z * 23.7);
  hugDeep *= hugDeep;
  hugP += (hugJit * mix(1.4, mix(3.5, 7.0, uHugFlow.x), hugSoft) + drift.xy * 1.2 * uHugFlow.x
    + hugIn * hugSoft * hugDeep * mix(16.0, 24.0, uHugFlow.x)) * uPx;
  float scanW = uHugOn.y * step(0.84, aSeed.z);
  float scanWake = step(aSeed.y, 0.45) * fract(aSeed.y * 13.7);
  vec2 scanP = vec2(mix(uHug.x, uHug.z, fract(aSeed.x * 3.0 + aSeed.y)), uHugOn.z)
    + vec2(0.0, (hugJit.y * 1.2 + scanWake * 30.0) * uPx);
  hugP = mix(hugP, scanP, scanW);
  screen = mix(screen, hugP, hugW);

  vec2 away = screen - uPointer.xy;
  float near = exp(-dot(away, away) * 14.0) * uPointer.z * (1.0 - isLimb);
  screen += normalize(away + 0.0001) * near * 0.09;

  gl_Position = vec4(uCenter + screen * uScale, 0.0, 1.0);

  vec3 toCamera = normalize(vec3(-p.xy, CAMERA - p.z));
  float facing = dot(n, toCamera);
  float rim = pow(1.0 - clamp(abs(facing), 0.0, 1.0), 2.4);
  float key = max(dot(n, normalize(vec3(-0.5, 0.8, 0.55))), 0.0);
  float bounce = max(dot(n, normalize(vec3(0.0, -0.85, 0.5))), 0.0);
  float light = 0.07 + 0.45 * key * key + 1.1 * rim + 0.7 * pow(bounce, 3.0);
  light *= 1.0 - 0.3 * max(max(uGrid, uRows), max(uBars, max(uThink, max(uVoice, uEyes))));
  light += glow + near * 0.45;
  light = mix(light, 0.8 * open * core, isEye);
  light *= mix(1.0, 0.3 + 0.14 * sin(uTime * 1.2), uSleep);
  light *= fade;
  light *= mix(0.1, 1.0, smoothstep(-0.2, 0.15, facing));
  float hemY = mix(aPos.y, mix(tubeP.y, hand.y, isHand), isLimb);
  float hem = smoothstep(-1.0, -0.3, hemY);
  hem = mix(hem, smoothstep(-0.92, -0.62, hemY), uRows);
  float heldDepth = (HUG_CUT - p.y) / HUG_SINK;
  float heldOval = length(vec2(p.x / (BUST_HALF + FILLET_X), max(heldDepth, 0.0)));
  float heldHem = mix(mix(0.6, 1.0, smoothstep(HUG_CUT, HUG_CUT + 0.3, hemY)),
    0.6 * (1.0 - smoothstep(0.15, 1.0, heldOval)), step(0.0, heldDepth));
  hem = mix(hem, max(hem * step(heldDepth, 0.0), heldHem), uHugOn.x * surface);
  float reaching = smoothstep(0.0, 0.25, armA.z);
  light *= mix(hem, mix(hem, 1.0, armA.z) * reaching, isLimb);
  light *= 0.85 + 0.15 * sin(uTime * 1.3 + aSeed.x * 40.0);
  light = mix(light, trail, isRing);
  light *= mix(uDensity, 1.0, isHand);
  float lineLight = mix(0.85, 0.16, glowGrain);
  float ringLight = 0.42 + 0.2 * sin(uTime * 2.2 + along * 18.0);
  float handLight = mix(light * 0.22, mix(lineLight, ringLight, ringW), max(lineW, ringW));
  handLight = mix(handLight, (1.0 - age) * 0.75, dusty);
  light = mix(light, handLight, isHand);

  float hugDense = clamp(hugPer / uPx / 2400.0, 0.3, 1.8) * uHugGain;
  float hugLight = (0.3 + 0.18 * uHugFlow.x * sin(hugFar * 16.0 - uHugFlow.y * 2.2)) * mix(1.0, 0.3 * (1.0 - hugDeep), hugSoft) * hugDense;
  hugLight *= mix(1.0, smoothstep(0.0, 0.05, hugTo) * smoothstep(1.0, 0.95, hugTo), uHugFlow.x);
  hugLight = mix(0.5, hugLight, smoothstep(0.5, 1.0, hugGo));
  hugLight = mix(hugLight, mix(0.5, 0.16 * (1.0 - scanWake), step(0.001, scanWake)), scanW);
  float hugUnder = (1.0 - hugUpright) * step(0.0, hugQ.y)
    * smoothstep(BUST_HALF + FILLET_X + 0.1, BUST_HALF - 0.1, abs(hugP.x)) * (1.0 - scanW);
  hugLight *= 1.0 - 0.85 * hugUnder;
  light = mix(light, hugLight, hugW);

  float inside = step(uOcc.x, screen.x) * step(screen.x, uOcc.z) * step(uOcc.w, screen.y) * step(screen.y, uOcc.y);
  vec4 core4 = uOcc + vec4(uOccOn.y, -uOccOn.y, -uOccOn.y, uOccOn.y);
  float deep = step(core4.x, screen.x) * step(screen.x, core4.z) * step(core4.w, screen.y) * step(screen.y, core4.y);
  light *= 1.0 - mix(inside * uOccOn.x * (1.0 - hugW), deep * armC.z, isLimb);

  vColor = mix(vec3(1.0), vec3(1.0, 0.72, 0.44), armC.y * isHand);

  float bodySize = max(1.0, uSize * (0.8 + 0.7 * light) * persp * (0.75 + 0.5 * aSeed.y) * (1.0 + isRing * (1.0 + 3.0 * isDisc)));
  float fxSize = uDpr * (1.0 + 0.8 * aSeed.y);
  gl_PointSize = mix(bodySize, max(bodySize, fxSize), isHand * max(max(lineW, ringW), dusty));
  gl_PointSize = mix(gl_PointSize, fxSize, hugW);
  vAlpha = clamp(light, 0.0, 1.0);
}
`,Cn=`
precision mediump float;
varying float vAlpha;
varying vec3 vColor;

void main() {
  float d = length(gl_PointCoord - 0.5);
  float a = smoothstep(0.5, 0.25, d) * vAlpha;
  gl_FragColor = vec4(vColor * a, a);
}
`,Ct={listening:"uListen",thinking:"uThink",research:"uGrid",review:"uRows",analyse:"uBars",voice:"uVoice",reading:"uEyes",halo:"uHalo",speaking:"uSpeak",error:"uGlitch",asleep:"uSleep",streaming:"uShed"},Mt={listening:{yaw:0,pitch:.16,roll:0,follow:.5},thinking:{yaw:.34,pitch:-.16,roll:0,follow:.15},voice:{yaw:0,pitch:.05,roll:.12,follow:.2},reading:{yaw:0,pitch:.1,roll:0,follow:.45},halo:{yaw:0,pitch:-.06,roll:0,follow:.6},error:{yaw:0,pitch:.04,roll:-.1,follow:.3},asleep:{yaw:0,pitch:.34,roll:.1,follow:0},streaming:{yaw:.25,pitch:-.04,roll:0,follow:.3}},Ht={yaw:0,pitch:0,roll:0,follow:1};function Lt(t,a,i){const l=t.createShader(a);return l?(t.shaderSource(l,i),t.compileShader(l),t.getShaderParameter(l,t.COMPILE_STATUS)?l:null):null}const Xe=(t,a,i)=>Math.min(i,Math.max(a,t));function Mn(t,{reduced:a,pointer:i,level:l,rig:h,mouth:x,density:y}){const c=t.getContext("webgl",{alpha:!0,antialias:!1,premultipliedAlpha:!0});if(!c)return null;const j=Lt(c,c.VERTEX_SHADER,Rn),R=Lt(c,c.FRAGMENT_SHADER,Cn),b=c.createProgram();if(!j||!R||!b||(c.attachShader(b,j),c.attachShader(b,R),c.linkProgram(b),!c.getProgramParameter(b,c.LINK_STATUS)))return null;c.useProgram(b);const w=y??(window.innerWidth<640?3e4:7e4),L=2400,m=18e3,d=3600,H=5e3,A=2*(d+H),E=w+L+m+A,C=w+L+m,D=jn(w),$=An(L),F={pos:new Float32Array(E*3),nor:new Float32Array(E*3)};F.pos.set(D.pos),F.pos.set($.pos,w*3),F.nor.set(D.nor),F.nor.set($.nor,w*3);for(let o=w+L;o<C;o++)F.pos[o*3+1]=rt+.86,F.nor[o*3+1]=1;const V=new Float32Array(E);V.fill(1,w,w+L),V.fill(2,w+L,C);const ne=new Float32Array(E*3);for(let o=0;o<2;o++){const f=C+o*(d+H);for(let k=0;k<d+H;k++){const M=f+k,q=k>=d;V[M]=q?4:3,ne[M*3]=q?(k-d+Math.random())/H:Math.random(),ne[M*3+1]=Math.random(),ne[M*3+2]=o;const _=Math.random()*Math.PI*2;F.nor[M*3]=Math.cos(_),F.nor[M*3+1]=Math.sin(_)}}const O=new Float32Array(E*3),Y=new Float32Array(E*3),ce=new Float32Array(E*3),g=new Float32Array(E),v=new Float32Array(E*3);for(let o=0;o<E;o++){g[o]=14+Math.random()*26;for(let f=0;f<3;f++)v[o*3+f]=Math.random()}if(Y.set(F.nor),a)O.set(F.pos);else for(let o=0;o<E*3;o++)O[o]=(Math.random()-.5)*6;const T=(o,f,k,M=3)=>{const q=c.createBuffer(),_=c.getAttribLocation(b,o);return c.bindBuffer(c.ARRAY_BUFFER,q),c.bufferData(c.ARRAY_BUFFER,f,k),c.enableVertexAttribArray(_),c.vertexAttribPointer(_,M,c.FLOAT,!1,0,0),q},X=T("aPos",O,c.DYNAMIC_DRAW);T("aNor",Y,c.STATIC_DRAW),T("aSeed",v,c.STATIC_DRAW),T("aKind",V,c.STATIC_DRAW,1),T("aArm",ne,c.STATIC_DRAW);const P=o=>c.getUniformLocation(b,o),He=P("uCenter"),je=P("uScale"),De=P("uSize"),I=P("uTime"),Qe=P("uBody"),Ze=P("uHead"),Ae=P("uRoll"),xe=P("uPointer"),ot=P("uRipple"),ye=P("uLevel"),it=P("uMouth"),Q=P("uHaloStyle"),B=["uArmA0","uArmA1","uArmB0","uArmB1","uArmC0","uArmC1","uRect0","uRect1"].map(P),we=P("uOcc"),ie=P("uOccOn"),Ee=P("uHug"),be=P("uHugOn"),et=P("uHugFlow");let qe=0;const me=P("uHugGain"),Be=P("uPx"),le=P("uDpr"),We=P("uDensity"),J=Object.keys(Ct),ct=J.map(o=>P(Ct[o])),Le=J.map(()=>0);c.disable(c.DEPTH_TEST),c.enable(c.BLEND),c.blendFunc(c.ONE,c.ONE_MINUS_SRC_ALPHA),c.clearColor(0,0,0,0);let Ye="idle",ue={width:0,height:0,cx:0,cy:0,unit:100},Pe=1,G=0,ze=0,Ne=0,_e=0,Te=1,re=0,oe=0,ae=0,Ge=0,tt=0,nt=100,ve=0,Ke=0;const mt=o=>{const f=Math.exp(-o*7),k=F.pos;for(let Z=0;Z<E;Z++){const de=g[Z]*o;for(let te=Z*3,Ie=te+3;te<Ie;te++){const $e=(ce[te]+(k[te]-O[te])*de)*f;ce[te]=$e,O[te]+=$e*o}}const M=Math.min(1,o*2.6);J.forEach((Z,de)=>{Le[de]+=((Ye===Z?1:0)-Le[de])*M});const q=Mt[Ye]??Ht;ze+=(q.yaw-ze)*M,Ne+=(q.pitch-Ne)*M,_e+=(q.roll-_e)*M,Te+=(q.follow-Te)*M;const _=Ye==="voice"?Xe(l.current,0,1):0;Ke+=(_-Ke)*Math.min(1,o*(_>Ke?20:6));const{x:W,y:U,on:K}=i.current,ee=t.getBoundingClientRect(),z=(W-ee.left-ue.cx)/ue.unit,ge=-(U-ee.top-ue.cy)/ue.unit;if(tt+=((K?1:0)-tt)*Math.min(1,o*5),K){const Z=Math.min(1,o*12);ae+=(z-ae)*Z,Ge+=(ge-Ge)*Z}const he=Math.min(1,o*3);re+=((K?Xe(z/3.5,-1,1):0)-re)*he,oe+=((K?Xe(-ge/3,-1,1):0)-oe)*he,nt+=o},gt=()=>{const o=h==null?void 0:h.current;o&&(ue.cx=o.x,ue.cy=o.y,ue.unit=Math.max(1,o.u));const{width:f,height:k,cx:M,cy:q,unit:_}=ue;c.uniform2f(He,M/f*2-1,1-q/k*2),c.uniform2f(je,_*2/f,_*2/k),c.uniform1f(De,Math.max(1,_*.0052)*Pe),c.uniform1f(Be,1/_),c.uniform1f(le,Pe),c.uniform1f(We,Xe((_/150)**.9,.16,1));const W=K=>(K-M)/_,U=K=>-(K-q)/_;if(!o){for(const K of B)c.uniform4f(K,0,0,0,0);c.uniform2f(ie,0,0),c.uniform3f(be,0,0,0),c.uniform3f(et,0,0,14/_);return}["r","l"].forEach((K,ee)=>{const z=ge=>o[K+ge]??0;c.uniform4f(B[ee],W(z("Hx")),U(z("Hy")),z("Reach"),z("Bend")),c.uniform4f(B[2+ee],W(z("Ex")),U(z("Ey")),z("Line"),z("Ring")),c.uniform4f(B[4+ee],z("Dust"),z("Warm"),z("Occlude"),0),c.uniform4f(B[6+ee],W(z("RectL")),U(z("RectT")),W(z("RectR")),U(z("RectB")))}),c.uniform4f(we,W(o.occL),U(o.occT),W(o.occR),U(o.occB)),c.uniform2f(ie,o.occOn,o.occInset/_),c.uniform4f(Ee,W(o.hugL),U(o.hugT),W(o.hugR),U(o.hugB)),c.uniform3f(be,o.hug,o.hugScan,U(o.hugScanY)),c.uniform3f(et,o.hugFlow??0,qe,(o.hugRad??14)/_),c.uniform1f(me,Tn)},Fe=()=>{if(!ue.width)return;c.clear(c.COLOR_BUFFER_BIT),gt(),c.uniform1f(I,G);const o=h==null?void 0:h.current;c.uniform2f(Ze,ze+re*.5*Te+((o==null?void 0:o.yaw)??0),Ne+oe*.24*Te+((o==null?void 0:o.pitch)??0)),c.uniform2f(Qe,re*.12*Te+Math.sin(G*.4)*.05,oe*.05*Te+Math.sin(G*.31)*.02),c.uniform1f(Ae,_e+((o==null?void 0:o.roll)??0)),c.uniform1f(ye,Ke);const f=x==null?void 0:x.current;c.uniform2f(it,f?Xe(f.open,0,1):-1,f?f.wide:1),c.uniform3f(xe,ae,Ge,tt),c.uniform2f(ot,nt,ve),ct.forEach((k,M)=>c.uniform1f(k,Le[M])),c.bindBuffer(c.ARRAY_BUFFER,X),c.bufferSubData(c.ARRAY_BUFFER,0,O),c.drawArrays(c.POINTS,0,E)};let Oe=0,e=0;const r=o=>{var k;const f=Math.min(.033,(o-e)/1e3);e=o,G+=f,qe+=f*Xe(((k=h==null?void 0:h.current)==null?void 0:k.hugFlow)??0,0,1),mt(f),Fe(),Oe=requestAnimationFrame(r)},s=()=>{Oe||a||(e=performance.now(),Oe=requestAnimationFrame(r))},p=()=>{cancelAnimationFrame(Oe),Oe=0},S=new IntersectionObserver(([o])=>o.isIntersecting?s():p());return S.observe(t),{setState(o){if(Ye=o,!a)return;J.forEach((k,M)=>Le[M]=o===k?1:0);const f=Mt[o]??Ht;ze=f.yaw,Ne=f.pitch,_e=f.roll,Fe()},setHaloStyle(o){c.uniform1f(Q,o),a&&Fe()},ripple(o){a||(nt=0,ve=o)},refresh(){Fe()},pulse(){if(a)return;const o=F.nor;for(let f=0;f<E;f++){const k=.5+Math.random()*1.1;for(let M=f*3,q=M+3;M<q;M++)ce[M]+=o[M]*k}},setFrame(o,f,k,M,q){Pe=Math.min(window.devicePixelRatio||1,2);const _=Math.max(1,Math.round(o*Pe)),W=Math.max(1,Math.round(f*Pe));(t.width!==_||t.height!==W)&&(t.width=_,t.height=W,c.viewport(0,0,_,W)),ue={width:o,height:f,cx:k,cy:M,unit:q},a&&Fe()},destroy(){p(),S.disconnect()}}}const sn="(prefers-reduced-motion: reduce)";function Hn(t){const a=window.matchMedia(sn);return a.addEventListener("change",t),()=>a.removeEventListener("change",t)}function Ln(){return u.useSyncExternalStore(Hn,()=>window.matchMedia(sn).matches,()=>!1)}const Pn=2.25;function zn({state:t="idle",level:a,levelRef:i,followCursor:l=!0,className:h,density:x}){const y=u.useRef(null),c=u.useRef(null),j=u.useRef(null),R=u.useRef({x:0,y:0,on:!1}),b=u.useRef(0),w=Ln();u.useEffect(()=>{const m=y.current,d=c.current;if(!m||!d)return;const H=Mn(m,{reduced:w,pointer:R,level:b,density:x});if(!H)return;j.current=H,H.setState(t);const A=()=>{const C=m.getBoundingClientRect(),D=d.getBoundingClientRect();!C.width||!C.height||H.setFrame(C.width,C.height,D.left-C.left+D.width/2,D.top-C.top+D.height/2,D.height/Pn)},E=new ResizeObserver(A);return E.observe(m),E.observe(d),A(),()=>{E.disconnect(),H.destroy(),j.current=null}},[w,x]),u.useEffect(()=>{var m;(m=j.current)==null||m.setState(t)},[t,w]),u.useEffect(()=>{if(t!=="voice"){b.current=0;return}if(i){let A=0;const E=()=>{b.current=Math.max(0,Math.min(1,i.current||0)),A=requestAnimationFrame(E)};return A=requestAnimationFrame(E),()=>cancelAnimationFrame(A)}if(a!==void 0){b.current=a;return}let m=0;const d=performance.now(),H=A=>{const E=(A-d)/1e3,C=Math.max(0,Math.sin(E*1.3))**.4,D=.5+.5*Math.sin(E*17+Math.sin(E*5.3)*2);b.current=.12+.55*C*D,m=requestAnimationFrame(H)};return m=requestAnimationFrame(H),()=>cancelAnimationFrame(m)},[t,a,i]);const L=l&&t==="idle";return u.useEffect(()=>{L||(R.current={...R.current,on:!1})},[L]),n.jsx("div",{className:`overflow-hidden bg-black ${h??"relative h-[560px] w-full"}`,onPointerMove:m=>{m.pointerType!=="touch"&&(R.current={x:m.clientX,y:m.clientY,on:L})},onPointerLeave:()=>{R.current={...R.current,on:!1}},children:n.jsxs("div",{className:"relative h-full w-full",children:[n.jsx("canvas",{ref:y,"aria-hidden":!0,className:"pointer-events-none absolute inset-0 h-full w-full"}),n.jsx("div",{className:"absolute inset-0 grid place-items-center",children:n.jsx("div",{ref:c,className:"h-[80%] w-full"})})]})})}function Et(t){return t.replace(/\*\*|__|[`#>]/g,"").replace(/^\s*[-•*]\s+/gm,"").replace(/[ \t]+/g," ")}function Nn(t){return Et(t).replace(/https?:\/\/\S+/g,"").replace(/\s[—–]\s/g,", ").replace(/\s+/g," ").trim()}let ft=null;function _n(){if(ft)return ft;const t=800,a=new ArrayBuffer(44+t*2),i=new DataView(a),l=(h,x)=>{for(let y=0;y<x.length;y++)i.setUint8(h+y,x.charCodeAt(y))};return l(0,"RIFF"),i.setUint32(4,36+t*2,!0),l(8,"WAVE"),l(12,"fmt "),i.setUint32(16,16,!0),i.setUint16(20,1,!0),i.setUint16(22,1,!0),i.setUint32(24,8e3,!0),i.setUint32(28,16e3,!0),i.setUint16(32,2,!0),i.setUint16(34,16,!0),l(36,"data"),i.setUint32(40,t*2,!0),ft=URL.createObjectURL(new Blob([a],{type:"audio/wav"})),ft}class Fn{constructor(a){se(this,"ctx",null);se(this,"analyser",null);se(this,"element",null);se(this,"source",null);se(this,"queue",[]);se(this,"pending","");se(this,"spoken","");se(this,"playing",!1);se(this,"ended",!0);se(this,"gen",0);se(this,"frame",0);se(this,"sentences",0);se(this,"held","");se(this,"aborts",new Set);this.o=a}get busy(){return this.playing||this.queue.length>0}unlock(){try{const a=window.AudioContext||window.webkitAudioContext;if(!this.ctx&&a&&(this.ctx=new a,this.analyser=this.ctx.createAnalyser(),this.analyser.fftSize=512,this.analyser.connect(this.ctx.destination)),this.ctx&&this.ctx.state!=="running"&&this.ctx.resume().catch(()=>{}),this.ctx){const i=this.ctx.createBufferSource();i.buffer=this.ctx.createBuffer(1,1,22050),i.connect(this.ctx.destination),i.start(0)}}catch{}try{this.element||(this.element=new Audio),this.element.paused&&!this.playing&&(this.element.src=_n(),this.element.play().catch(()=>{}))}catch{}}begin(){this.stop(!0),this.ended=!1}push(a){this.pending+=a,this.cut(!1)}finish(){this.cut(!0),this.ended=!0,this.busy||this.idle()}say(a){this.begin(),this.push(a),this.finish()}stop(a=!0){var i,l;this.gen++,cancelAnimationFrame(this.frame);try{(i=this.source)==null||i.stop()}catch{}this.source=null,this.element&&!this.element.paused&&this.element.pause();try{(l=window.speechSynthesis)==null||l.cancel()}catch{}this.queue=[],this.pending="",this.held="",this.sentences=0,this.aborts.forEach(h=>h.abort()),this.aborts.clear(),this.spoken="",this.playing=!1,this.ended=!0,this.o.level.current=0,this.o.onCaption(null),a&&this.o.onSpeaking(!1)}idle(){this.o.level.current=0,this.o.onCaption(null),this.o.onSpeaking(!1)}cut(a){for(;;){const i=/([.!?…]+["'”’)\]]*)(\s+)|\n+/.exec(this.pending);if(!i)break;const l=i.index+(i[1]?i[1].length:0),h=this.pending.slice(0,l);if(i[1]==="."&&/\b(e\.g|i\.e|vs|Dr|Mr|Mrs|Ms|St|No|approx|etc)$/i.test(h)&&!/([.!?…]+["'”’)\]]*)(\s+)|\n+/.exec(this.pending.slice(i.index+i[0].length))&&!a)break;this.pending=this.pending.slice(i.index+i[0].length),this.gather(h)}if(this.pending.length>200){const i=Math.max(this.pending.lastIndexOf(", ",200),this.pending.lastIndexOf("; ",200));i>40&&(this.gather(this.pending.slice(0,i+1)),this.pending=this.pending.slice(i+2))}a&&(this.pending.trim()&&(this.held=(this.held+" "+this.pending).trim()),this.pending="",this.held&&(this.enqueue(this.held),this.held=""))}gather(a){if(a=a.replace(/^\s*[-•*]\s+/,"").replace(/^\s*\d+[.)]\s+/,""),!!a.trim()){if(this.sentences++,this.sentences===1){this.enqueue(a);return}this.held=(this.held+" "+a).trim(),(this.held.length>=140||!this.playing)&&(this.enqueue(this.held),this.held="")}}enqueue(a){const i=Et(a).replace(/\s+/g," ").trim(),l=Nn(a);i&&(this.queue.push({display:i,speech:l,sound:l&&/[a-z0-9]/i.test(l)?this.fetch(l):Promise.resolve(null)}),this.pump())}async fetch(a){if(!this.o.server||!this.o.speakUrl)return null;const i=this.gen,l=new AbortController;this.aborts.add(l);try{const h=await fetch(this.o.speakUrl,{signal:l.signal,method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json","X-CSRF-TOKEN":this.o.csrf(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({text:a})});if(h.status!==200||i!==this.gen)return null;const x=await h.arrayBuffer();if(this.ctx)try{return{buffer:await this.ctx.decodeAudioData(x.slice(0))}}catch{}return{url:URL.createObjectURL(new Blob([x],{type:"audio/mpeg"}))}}catch{return null}finally{this.aborts.delete(l)}}async pump(){if(this.playing)return;const a=this.queue.shift();if(!a){this.ended&&this.idle();return}this.playing=!0,this.o.onSpeaking(!0);const i=this.gen,l=await a.sound;if(i!==this.gen)return;const h=a.display.split(" "),x=h.map(w=>w.length+2),y=x.reduce((w,L)=>w+L,0),c=w=>{let L=0,m=0;for(const d of x){if(L>w*y)break;L+=d,m++}m=Math.max(1,Math.min(h.length,m)),this.o.onCaption({words:h,shown:m}),this.o.onProgress((this.spoken+" "+h.slice(0,m).join(" ")).trim())},j=()=>{i===this.gen&&(cancelAnimationFrame(this.frame),this.spoken=(this.spoken+" "+a.display).trim(),this.o.onProgress(this.spoken),this.source=null,this.playing=!1,this.o.level.current=0,this.pump())},R=new Uint8Array(256),b=(w,L)=>{const m=()=>{if(i===this.gen){if(c(Math.min(1,w())),L&&this.analyser){this.analyser.getByteTimeDomainData(R);let d=0;for(const H of R){const A=(H-128)/128;d+=A*A}this.o.level.current=Math.min(1,Math.sqrt(d/R.length)*4)}else{const d=performance.now()/1e3;this.o.level.current=.35+.25*Math.abs(Math.sin(d*7.3))*Math.abs(Math.sin(d*2.1))}this.frame=requestAnimationFrame(m)}};m()};try{if(l&&"buffer"in l&&this.ctx&&this.analyser&&(this.ctx.state!=="running"&&await this.ctx.resume().catch(()=>{}),this.ctx.state==="running")){const m=this.ctx.createBufferSource();m.buffer=l.buffer,m.connect(this.analyser);const d=this.ctx.currentTime;m.onended=j,this.source=m,m.start(),b(()=>(this.ctx.currentTime-d)/Math.max(.2,l.buffer.duration),!0);return}if(l&&"url"in l){const m=this.element??(this.element=new Audio);m.src=l.url,m.onended=()=>{URL.revokeObjectURL(l.url),j()},m.onerror=j,await m.play(),b(()=>m.duration?m.currentTime/m.duration:0,!1);return}if(a.speech&&window.speechSynthesis){const m=new SpeechSynthesisUtterance(a.speech);m.rate=1.04;const d=window.speechSynthesis.getVoices().find(C=>/en[-_]US/i.test(C.lang)&&/Samantha|Google US|Aria|Jenny|Natural/i.test(C.name));d&&(m.voice=d);const H=performance.now();let A=0;m.onboundary=C=>{A=C.charIndex},m.onend=j,m.onerror=j,window.speechSynthesis.speak(m);const E=Math.max(.6,a.speech.length/15);b(()=>Math.max(A/a.speech.length,(performance.now()-H)/1e3/E),!1);return}const w=performance.now(),L=Math.max(.6,a.display.length/18);b(()=>(performance.now()-w)/1e3/L,!1),setTimeout(j,L*1e3)}catch{j()}}}const vt="ws-agent-open",Pt="ws-agent-convo",St="ws-agent-nav",zt=/^(ok(ay)?[, ]*)?(stop( listening)?|that'?s (all|it)|thanks?( you)?,? that'?s (all|it)|bye|goodbye|never ?mind|we'?re done)[.! ]*$/i,Nt="ws-agent-thread",kt="ws-agent-last",Je=()=>{var t;return((t=document.querySelector('meta[name="csrf-token"]'))==null?void 0:t.content)??""},pe=()=>Math.random().toString(36).slice(2,10),pt=typeof window<"u"?window.SpeechRecognition||window.webkitSpeechRecognition:void 0,jt="ws-jarvis-voice",_t="ws-jarvis-hands-free";function At(t){var a;try{const i=new URL(t,location.origin);if(i.origin!==location.origin||window.top!==window.self)return!1;let l=document.getElementById("ws-stage");const h=new URL(i.href);return h.searchParams.set("stage","1"),l?(a=l.contentWindow)==null||a.location.assign(h.href):(l=document.createElement("iframe"),l.id="ws-stage",l.title="CRM page",l.addEventListener("load",()=>{try{const x=l.contentWindow;if(x.location.href==="about:blank")return;const y=new URL(x.location.href);if(!y.pathname.startsWith("/admin")||y.pathname.startsWith("/admin/login")){y.searchParams.delete("stage"),location.href=y.href;return}y.searchParams.delete("stage"),history.replaceState({wsStage:y.href},"",y.href),document.title=x.document.title,x.document.querySelectorAll("a[href]").forEach(c=>{const j=c;(j.target==="_top"||j.target==="_parent")&&(j.target="")})}catch{}}),l.src=h.href,history.pushState({wsStage:i.href},"",i.href),document.body.appendChild(l),window.addEventListener("popstate",x=>{const y=x.state;y!=null&&y.wsStage?document.documentElement.classList.add("ws-stage-on"):document.documentElement.classList.remove("ws-stage-on")})),document.documentElement.classList.add("ws-stage-on"),!0}catch{return!1}}const Ft=typeof navigator<"u"&&/Mac|iPhone|iPad/.test(navigator.platform),Ot=typeof navigator<"u"&&(/iPhone|iPad|iPod/.test(navigator.userAgent)||navigator.platform==="MacIntel"&&navigator.maxTouchPoints>1);var Gt;const It=typeof window<"u"&&typeof window.MediaRecorder<"u"&&!!((Gt=navigator.mediaDevices)!=null&&Gt.getUserMedia),On="Microphone access is off for this site. To turn it on: tap aA in the address bar → Website Settings → Microphone → Allow. Or open Settings → Apps → Safari → Microphone and choose Allow. Then tap the mic again; no reload needed.",In="Microphone access is blocked for this site. Click the lock or site icon in the address bar, allow the microphone, then tap the mic again.",Ut="I couldn't find a microphone on this device.",Un={off:"",asking:"Waiting for the microphone",listening:"Listening",transcribing:"Transcribing",blocked:"Microphone blocked"};async function Dt(t,a){const i=await fetch(t,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":Je(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify(a)}),l=await i.json().catch(()=>({}));if(i.status===429)throw new Error("Give me a few seconds: too many requests in a row.");if(!i.ok&&!l.reply)throw new Error(l.message||"Something went wrong. Try again.");return l}function qt(t){return t.slice(-14).map(a=>{if(a.from==="me")return{role:"user",content:a.text};const i=a.type==="action"?`[card: ${a.proposal.title}${a.proposal.lead?" · "+a.proposal.lead:""}${a.done?a.done.ok?" — confirmed and saved":" — cancelled":" — waiting for confirm"}]`:a.type==="draft"?`[email draft to ${a.draft.to_name||a.draft.lead}: ${a.draft.subject}]`:a.type==="brief"?a.sections.map(l=>l.title+": "+l.items.map(h=>h.title).join("; ")).join(`
`):"";return{role:"assistant",content:[a.text,i].filter(Boolean).join(`
`).slice(0,1500)}}).filter(a=>a.content.trim())}const Dn={idle:"Ready",listening:"Listening",voice:"Listening…",thinking:"Thinking",analyse:"Going through your CRM",review:"Writing",speaking:"Answering",error:"Something went wrong"};function qn({config:t}){const[a,i]=u.useState(()=>{try{return sessionStorage.getItem(vt)==="1"}catch{return!1}}),[l,h]=u.useState(()=>{try{return sessionStorage.getItem(Pt)==="1"}catch{return!1}}),x=u.useRef(l),y=u.useRef(null),[c,j]=u.useState(!1),[R,b]=u.useState(""),[w,L]=u.useState(!1),[m,d]=u.useState("idle"),[H,A]=u.useState(()=>{try{return JSON.parse(sessionStorage.getItem(Nt)||"[]")}catch{return[]}}),E=u.useRef([]);E.current=H;const C=u.useRef(0),[D,$]=u.useState(null),[F,V]=u.useState(!1),[ne,O]=u.useState(null),Y=u.useRef(null),[ce,g]=u.useState([]),v=u.useRef([]),T=u.useRef(new Set),X=u.useRef(0),P=u.useRef(0),He=u.useRef(null),je=u.useRef(null),De=u.useCallback(e=>{const r=e.toLowerCase(),s=v.current.filter(p=>!T.current.has(p.kind+p.name)&&p.name.length>3&&r.includes(p.name.toLowerCase()));s.length&&(s.forEach(p=>T.current.add(p.kind+p.name)),g(p=>[...p,...s].slice(-4)))},[]),I=u.useRef(null);!I.current&&typeof window<"u"&&(I.current=new Fn({speakUrl:t.speakUrl,server:!!(t.speakUrl&&t.voice),csrf:Je,level:C,onCaption:e=>{e&&$(e)},onProgress:e=>{Y.current&&O({id:Y.current,text:e}),De(e)},onSpeaking:e=>{if(V(e),e){d("speaking");return}Y.current=null,O(null),d(r=>r==="speaking"?"idle":r),je.current&&clearTimeout(je.current),je.current=setTimeout(()=>$(null),2500)}}));const Qe=u.useRef(new Map),Ze=u.useRef(null),Ae=u.useRef(null),xe=u.useRef(null),ot=hn(),[ye,it]=u.useState(()=>{try{return localStorage.getItem(jt)!=="0"}catch{return!0}}),[Q,B]=u.useState("off"),we=Q==="listening"||Q==="asking",ie=u.useRef(null),Ee=u.useRef(null),be=u.useRef(null),et=()=>{try{const e=window.AudioContext||window.webkitAudioContext;(!be.current||be.current.state==="closed")&&(be.current=new e),be.current.state!=="running"&&be.current.resume().catch(()=>{})}catch{}},qe=!!t.transcribeUrl&&It&&(Ot||!pt||!!t.serverListen),me=qe||!!pt;u.useRef(null);const Be=u.useRef(!1),le=u.useCallback(()=>{var e,r;(e=I.current)!=null&&e.busy&&(P.current=X.current),(r=I.current)==null||r.stop()},[]),We=u.useCallback(e=>{var r;e.trim()&&((r=I.current)==null||r.say(e))},[]),[J,ct]=u.useState(()=>{try{return localStorage.getItem(_t)==="1"}catch{return!1}}),Le=u.useRef(J);u.useEffect(()=>{Le.current=J;try{localStorage.setItem(_t,J?"1":"0")}catch{}},[J]);const Ye=()=>{var e;if((e=I.current)==null||e.unlock(),J){ct(!1),h(!1),le(),ae(!0);return}if(ct(!0),!ye){it(!0);try{localStorage.setItem(jt,"1")}catch{}}me&&!we&&!w&&ve()};u.useEffect(()=>{if(!J||!a)return;const e=r=>{var S,o;if(r.defaultPrevented||r.button!==0||r.metaKey||r.ctrlKey||r.shiftKey||r.altKey)return;const s=(o=(S=r.target)==null?void 0:S.closest)==null?void 0:o.call(S,"a[href]");if(!s||s.closest("#ws-agent")||s.target&&s.target!=="_self"||s.hasAttribute("download"))return;const p=new URL(s.href,location.href);p.origin!==location.origin||!p.pathname.startsWith("/admin")||p.pathname.includes("logout")||p.pathname===location.pathname&&p.hash||At(p.href)&&r.preventDefault()};return document.addEventListener("click",e),()=>document.removeEventListener("click",e)},[J,a]),u.useEffect(()=>{if(!J||!a)return;const e=()=>{var r,s;(r=I.current)==null||r.unlock(),me&&!ie.current&&!Ee.current&&!((s=I.current)!=null&&s.busy)&&ve()};return document.addEventListener("pointerdown",e,{once:!0,capture:!0}),()=>document.removeEventListener("pointerdown",e,{capture:!0})},[]);const ue=()=>{var e;(e=I.current)==null||e.unlock(),it(r=>{const s=!r;try{localStorage.setItem(jt,s?"1":"0")}catch{}return s||(le(),d("idle")),s})},Pe=()=>{var e;(e=I.current)==null||e.unlock(),i(!0)};u.useEffect(()=>{try{sessionStorage.setItem(Nt,JSON.stringify(H.slice(-30)))}catch{}},[H]),u.useEffect(()=>{try{sessionStorage.setItem(vt,a?"1":"0")}catch{}a||h(!1)},[a]),u.useEffect(()=>{x.current=l;try{sessionStorage.setItem(Pt,l?"1":"0")}catch{}},[l]),u.useEffect(()=>{var e;(e=Ze.current)==null||e.scrollTo({top:Ze.current.scrollHeight,behavior:ot?"auto":"smooth"})},[H,w,ot]),u.useEffect(()=>{const e=s=>{var p,S;(s.metaKey||s.ctrlKey)&&!s.shiftKey&&s.key.toLowerCase()==="j"?(s.preventDefault(),(p=I.current)==null||p.unlock(),i(o=>!o)):s.key==="Escape"&&a&&(h(!1),(S=I.current)!=null&&S.busy?le():ie.current||Ee.current?ae(!0):i(!1))};window.addEventListener("keydown",e);const r=()=>{var s;(s=I.current)==null||s.unlock(),i(!0)};return window.addEventListener("ws-agent-open",r),()=>{window.removeEventListener("keydown",e),window.removeEventListener("ws-agent-open",r)}},[a]),u.useEffect(()=>{if(a){j(!0);try{localStorage.setItem("ws-jarvis-met","1")}catch{}requestAnimationFrame(()=>{var e;return(e=Ae.current)==null?void 0:e.focus()})}else le(),ae(!0)},[a,le]);const G=(e,r)=>{xe.current&&clearTimeout(xe.current),d(e),xe.current=setTimeout(()=>d("idle"),r)},ze=(e,r)=>{const s={id:pe(),from:"agent",text:String(e.reply||"")},p=e.type==="brief"?{...s,type:"brief",sections:e.sections||[]}:e.type==="draft"?{...s,type:"draft",draft:e.draft}:e.type==="task"?{...s,type:"task",task:e.task}:e.type==="action"&&e.proposal?{...s,type:"action",proposal:e.proposal}:{...s,type:e.type==="error"?"error":"answer"};A(S=>[...S,p]),r&&e.type!=="error"&&p.text?We(p.text):G(e.type==="error"?"error":"speaking",e.type==="error"?2600:2e3)},Ne=e=>{const r=(Array.isArray(e)?e:[]).find(s=>(s==null?void 0:s.type)==="navigate");if(r!=null&&r.url){try{const s=new URL(r.url,location.origin);if(s.origin!==location.origin)return;y.current=s.href}catch{return}A(s=>[...s,{id:pe(),from:"agent",type:"answer",text:"Opening "+(r.label||"that page")+"…"}])}},_e=(e,r)=>(Array.isArray(e)?e:[]).filter(s=>(s==null?void 0:s.type)!=="navigate").map(s=>s.type==="action"&&s.proposal?{id:pe(),from:"agent",type:"action",text:"",proposal:s.proposal,group:r}:s.type==="draft"&&s.draft?{id:pe(),from:"agent",type:"draft",text:"",draft:s.draft}:{id:pe(),from:"agent",type:"brief",text:"",sections:s.sections||[]}),Te=(e,r)=>{const s=Et(r).replace(/\s+/g," ").trim();Y.current=e,O({id:e,text:s});const p=s.split(" ").slice(-14);s&&$({words:p,shown:p.length}),De(s)},re=async(e,r="ask")=>{var f,k,M,q,_,W;const s=e.trim();if(r==="ask"&&!s)return;(f=He.current)==null||f.abort(),He.current=null;const p=++X.current;(k=I.current)==null||k.stop(),(M=I.current)==null||M.unlock();const S=ye||Be.current;Be.current=!1;const o=()=>S&&P.current!==p;v.current=[],T.current=new Set,g([]),$(null);try{sessionStorage.setItem(kt,String(Date.now()))}catch{}A(U=>[...U,{id:pe(),from:"me",text:r==="brief"?"Give me a few ideas":s}]),b(""),L(!0),xe.current&&clearTimeout(xe.current),d(r==="brief"||/attention|brief|focus|today|priorit|ideas/i.test(s)?"analyse":/email|draft|write/i.test(s)?"review":"thinking");try{if(!(r==="ask"&&!!t.streamUrl&&typeof ReadableStream<"u"&&typeof TextDecoder<"u")){const N=r==="brief"?await Dt(t.briefUrl,{}):await Dt(t.askUrl,{message:s,history:qt(E.current),page:{path:location.pathname,title:document.title}});if(p!==X.current)return;if(N.type==="agent"){v.current=Array.isArray(N.records)?N.records:[];const fe=pe();A(Ce=>[...Ce,{id:fe,from:"agent",type:"answer",text:String(N.reply||""),steps:N.steps||[]},..._e(N.cards,fe)]),Ne(N.cards),S&&N.reply?(Y.current=fe,We(String(N.reply))):(De(String(N.reply||"")),G("speaking",2e3))}else ze(N,S);return}const K=new AbortController;He.current=K;const ee=await fetch(t.streamUrl,{method:"POST",credentials:"same-origin",signal:K.signal,headers:{Accept:"text/event-stream","Content-Type":"application/json","X-CSRF-TOKEN":Je(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({message:s,history:qt(E.current),page:{path:location.pathname,title:document.title}})});if(ee.status===429)throw new Error("Give me a few seconds: too many requests in a row.");if(!ee.ok||!ee.body){const N=await ee.json().catch(()=>({}));throw new Error(N.message||"Something went wrong. Try again.")}const z=pe();let ge="",he=!1,Z=!1,de=[],te=null;S&&((q=I.current)==null||q.begin());const Ie=ee.body.getReader(),$e=new TextDecoder;let Se="";const rn=N=>{var fe,Ce,lt;if(N.t==="step"){if(de=[...de,String(N.text)],d("analyse"),o()&&!he&&!Z){Z=!0;const ke=String(N.text);(fe=I.current)==null||fe.push((/deal/i.test(ke)?"Let me pull up your deals.":/task/i.test(ke)?"Checking your tasks.":/web/i.test(ke)?"Let me look that up online.":/report/i.test(ke)?"Let me run the numbers.":"Let me look that up.")+" ")}return}if(N.t==="records"){v.current=N.records||[];return}if(N.t==="reset"){ge="",o()&&((Ce=I.current)==null||Ce.begin()),he&&O({id:z,text:""});return}if(N.t==="done"){te=N;return}N.t==="text"&&(he||(he=!0,Y.current=z,O({id:z,text:""}),A(ke=>[...ke,{id:z,from:"agent",type:"answer",text:"",steps:de}]),d("speaking")),ge+=String(N.text),o()?(lt=I.current)==null||lt.push(String(N.text)):Te(z,ge))};for(;;){const{value:N,done:fe}=await Ie.read();if(p!==X.current){Ie.cancel().catch(()=>{});return}if(fe)break;Se+=$e.decode(N,{stream:!0});let Ce;for(;(Ce=Se.indexOf(`

`))>=0;){const lt=Se.slice(0,Ce);Se=Se.slice(Ce+2);const ke=lt.split(`
`).find(on=>on.startsWith("data:"));if(ke)try{rn(JSON.parse(ke.slice(5)))}catch{}}}const Re=te;if(!Re)throw new Error("The answer was cut off. Try again.");if(Re.type!=="agent"){he&&A(N=>N.filter(fe=>fe.id!==z)),Y.current=null,O(null),ze(Re,o());return}v.current=Re.records||v.current;const yt=String(Re.reply||"");A(N=>[...N.filter(fe=>fe.id!==z),{id:z,from:"agent",type:"answer",text:yt,steps:Re.steps||de},..._e(Re.cards,z)]),Ne(Re.cards),o()?he?(W=I.current)==null||W.finish():(Y.current=z,(_=I.current)==null||_.say(yt)):(De(yt),Y.current=null,O(null),je.current&&clearTimeout(je.current),je.current=setTimeout(()=>$(null),4e3),G("speaking",1500))}catch(U){if(p!==X.current||(U==null?void 0:U.name)==="AbortError")return;Y.current=null,O(null),A(K=>[...K,{id:pe(),from:"agent",type:"error",text:U instanceof Error?U.message:"Something went wrong."}]),G("error",2600)}finally{p===X.current&&(L(!1),He.current=null)}};u.useEffect(()=>{if(!a)return;let e=0;try{e=Number(sessionStorage.getItem(kt)||0)}catch{}if(E.current.length&&Date.now()-e<2*3600*1e3)return;try{sessionStorage.setItem(kt,String(Date.now()))}catch{}const r=t.userName.split(" ")[0]||"there",s=new Date().getHours(),p=s<5?`Hey ${r}, burning the midnight oil?`:s<12?`Good morning, ${r}! How's it going?`:s<18?`Hey ${r}, how's it going?`:`Good evening, ${r}! How's your day been?`,S=t.newAccount?`Hey ${r}, welcome to Jarvis! Your account is brand new, so there's not much here yet. I can get you set up: bring in your leads from a CSV, or tell me how your deals move and I'll build your pipeline. Where do you want to start?`:`${p} What can I help you with today, or want a few ideas?`,o=pe();A(f=>[...f,{id:o,from:"agent",type:"answer",text:S}]),ye?(Y.current=o,We(S)):G("speaking",1600)},[a]);const oe=(e,r="error")=>A(s=>[...s,{id:pe(),from:"agent",type:r,text:e}]),ae=(e=!1)=>{const r=Ee.current;if(r){if(r.timers.forEach(s=>clearTimeout(s)),e&&(r.rec.ondataavailable=null),r.rec.state!=="inactive")try{r.rec.stop()}catch{}r.stream.getTracks().forEach(s=>s.stop()),Ee.current=null,e&&(B("off"),d("idle"))}if(ie.current){const s=ie.current;ie.current=null;try{e?s.abort():s.stop()}catch{}e&&(B("off"),d("idle"))}},Ge=()=>{h(!1),ae(!0),B("blocked"),oe(Ot?On:In),G("error",2600),setTimeout(()=>B(e=>e==="blocked"?"off":e),6e3)},tt=async e=>{if(!e.size){B("off"),d("idle");return}B("transcribing"),d("thinking");try{const r=new FormData,s=e.type.includes("webm")?"webm":e.type.includes("ogg")?"ogg":"m4a";r.append("audio",e,"jarvis."+s),r.append("language",(navigator.language||"en").slice(0,2));const p=await fetch(t.transcribeUrl,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","X-CSRF-TOKEN":Je(),"X-Requested-With":"XMLHttpRequest"},body:r}),S=await p.json().catch(()=>({}));if(B("off"),!p.ok){oe(S.message||"I couldn't make out the recording. Try again, or type it."),G("error",2600);return}const o=String(S.text||"").trim();if(!o){const f=e.size>24e3;if(x.current&&!f){h(!1),d("idle");return}oe(f?"I heard you but couldn't make out the words. Say it again, a little closer to the mic.":"I didn't catch anything. Tap the mic and try again, a little closer.","answer"),d("idle");return}if(zt.test(o)){h(!1),d("idle");return}Be.current=!0,re(o)}catch{B("off"),oe("I couldn't reach the server to transcribe that. Check the connection and try again."),G("error",2600)}},nt=async()=>{B("asking"),d("voice");let e;try{e=await navigator.mediaDevices.getUserMedia({audio:{echoCancellation:!0,noiseSuppression:!0}})}catch(f){const k=f==null?void 0:f.name;k==="NotAllowedError"||k==="SecurityError"?Ge():(B("off"),oe(k==="NotFoundError"?Ut:"The microphone didn't start. Close other apps using it and try again."),G("error",2600));return}const r=["audio/mp4","audio/webm;codecs=opus","audio/webm","audio/ogg"].find(f=>{var k;return(k=MediaRecorder.isTypeSupported)==null?void 0:k.call(MediaRecorder,f)});let s;try{s=r?new MediaRecorder(e,{mimeType:r}):new MediaRecorder(e)}catch{e.getTracks().forEach(f=>f.stop()),B("off"),oe("This browser can't record audio. Type your message instead."),G("error",2600);return}const p=[];s.ondataavailable=f=>{var k;(k=f.data)!=null&&k.size&&p.push(f.data)},s.onstop=()=>{s.ondataavailable&&tt(new Blob(p,{type:s.mimeType||r||"audio/mp4"}))};const S=[window.setTimeout(()=>ae(),t.serverListen?6e4:3e4)],o={rec:s,stream:e,timers:S};Ee.current=o;try{et();const f=be.current;o.ctx=f;const k=f.createAnalyser();k.fftSize=1024;const M=f.createMediaStreamSource(e);M.connect(k),S.push(window.setTimeout(()=>{try{M.disconnect()}catch{}},61e3));const q=new Uint8Array(k.fftSize);let _=!1,W=0,U=3,K=0,ee=!1;const z=performance.now(),ge=()=>{if(Ee.current!==o)return;k.getByteTimeDomainData(q);let he=0,Z=0;for(const $e of q){const Se=Math.abs($e-128);he+=Se*Se,Z=Math.max(Z,Se)}const de=Math.sqrt(he/q.length);Z>0&&(ee=!0),C.current=Math.min(1,Z/40);const te=performance.now();if(!ee&&te-z>1500){C.current=.3;return}const Ie=de>Math.max(2.5,U*2)||Z>Math.max(10,U*4);if(Ie||(U=U*.95+de*.05),Ie)K+=1,K>=2&&(_=!0),W=te;else if(_&&te-W>(t.serverListen?1800:1600)){C.current=0,ae();return}else if(!_&&x.current&&te-W>1e4){C.current=0,ae();return}S.push(window.setTimeout(ge,80))};W=performance.now(),ge()}catch{}s.start(),B("listening")},ve=()=>{var p;if(Q==="transcribing"||Q==="asking")return;if(we){ae();return}if((p=I.current)==null||p.unlock(),qe&&et(),le(),h(!0),qe){nt();return}if(!pt)return;const e=new pt;e.lang=navigator.language||"en-US",e.interimResults=!0,e.continuous=!1;let r="",s=!1;e.onresult=S=>{r=Array.from(S.results).map(o=>{var f;return((f=o[0])==null?void 0:f.transcript)??""}).join(" ").trim(),b(r)},e.onerror=S=>{if(s=!0,ie.current=null,S.error==="not-allowed"||S.error==="service-not-allowed"){Ge();return}B("off"),d("idle"),S.error==="audio-capture"?oe(Ut):S.error==="network"&&oe("Speech recognition needs a connection. Try again, or type it.")},e.onend=()=>{if(ie.current=null,!s){if(B("off"),r&&zt.test(r.trim())){h(!1),b(""),d("idle");return}r?(Be.current=!0,re(r)):(h(!1),d("idle"))}},ie.current=e,B("listening"),d("voice"),window.setTimeout(()=>{if(ie.current===e&&!r){s=!0;const S=x.current;if(h(!1),ae(!0),S)return;oe(t.transcribeUrl&&It?"I didn't hear anything. Tap the mic and try again.":"Voice input isn't responding in this browser. Type your message instead.","answer")}},12e3);try{e.start()}catch{ie.current=null,B("off"),d("idle")}};u.useEffect(()=>{if(!a||w||F||Q!=="off")return;if(y.current){const r=y.current;y.current=null;const s=window.setTimeout(()=>{if(!At(r)){try{sessionStorage.setItem(vt,"1"),sessionStorage.setItem(St,"1")}catch{}location.href=r}},500);return()=>window.clearTimeout(s)}if(!(l||J)||!me)return;const e=window.setTimeout(()=>{var r,s;(x.current||Le.current)&&!((r=I.current)!=null&&r.busy)&&!((s=Ae.current)!=null&&s.value.trim())&&ve()},650);return()=>window.clearTimeout(e)},[a,w,F,Q,l,J,H.length]),u.useEffect(()=>{let e=!1;try{e=sessionStorage.getItem(St)==="1",sessionStorage.removeItem(St)}catch{}e&&d("listening")},[]);const Ke=e=>{b(e),x.current&&(h(!1),ae(!0)),!w&&(xe.current&&clearTimeout(xe.current),d(e.trim()?"listening":"idle"))},mt=async(e,r)=>{var s;if(!t.actUrl)return"Changes aren't available here.";d("thinking");try{const p=await fetch(t.actUrl,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":Je(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({action:e.proposal.action,organization_id:e.proposal.organization_id,fields:r})}),S=await p.json().catch(()=>({}));return p.ok?(A(o=>o.map(f=>f.id===e.id?{...f,done:{ok:!0,message:S.message,url:S.url}}:f)),G("speaking",1800),ye&&We(S.message),null):(G("error",2400),(S.errors?(s=Object.values(S.errors)[0])==null?void 0:s[0]:null)||S.message||"That didn't save. Check the details and try again.")}catch{return G("error",2400),"I couldn't reach the CRM. Check the connection and try again."}},gt=async e=>{try{if(!(await fetch(t.tasksUrl,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":Je(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({title:e.task.title,due:e.task.due,organization_id:e.task.organization_id})})).ok)throw new Error;A(s=>s.map(p=>p.id===e.id?{...p,done:"added"}:p)),G("speaking",1200)}catch{A(r=>[...r,{id:pe(),from:"agent",type:"error",text:"That task was not added. Try again from the Tasks board."}]),G("error",2600)}},Fe=e=>{try{sessionStorage.setItem("ws-agent-draft",JSON.stringify({path:new URL(e.lead_url,location.origin).pathname,to:e.to,subject:e.subject,body:e.body}))}catch{}At(e.lead_url+"#agent-draft")||location.assign(e.lead_url+"#agent-draft")},Oe=[{label:"Give me ideas",act:()=>re("","brief")},{label:"Draft a follow-up email…",act:()=>{var e;b("Draft a follow-up email to "),(e=Ae.current)==null||e.focus()}},{label:"Which deals went quiet?",act:()=>re("Which deals went quiet this week?")},...t.aiReady?[{label:"Revive my hottest quiet deals",act:()=>re("Find my 3 hottest deals that went quiet, draft a follow-up for each, and set a follow-up task for Friday.")}]:[],{label:"Log a call…",act:()=>{var e;b("Log a call with "),(e=Ae.current)==null||e.focus()}},{label:"Remind me to…",act:()=>{var e;b("Remind me tomorrow to "),(e=Ae.current)==null||e.focus()}}];return n.jsxs(n.Fragment,{children:[n.jsx(dn,{children:!a&&n.jsxs(Tt.button,{type:"button",className:"ws-agent-fab",onClick:Pe,"aria-label":`Open Jarvis (${Ft?"⌘":"Ctrl"}+J)`,title:`Jarvis · ${Ft?"⌘":"Ctrl"}+J`,initial:{opacity:0,scale:.6},animate:{opacity:1,scale:1},exit:{opacity:0,scale:.6},transition:{type:"spring",stiffness:380,damping:26},children:[n.jsx("span",{className:"ws-agent-orb","aria-hidden":"true"}),n.jsx(pn,{size:18,strokeWidth:1.8,"aria-hidden":"true"})]},"agent-fab")}),c&&n.jsxs(Tt.section,{className:"ws-agent-panel",role:"dialog","aria-label":"Jarvis","aria-hidden":!a,initial:!1,animate:a?{opacity:1,y:0,scale:1,pointerEvents:"auto"}:{opacity:0,y:24,scale:.96,pointerEvents:"none"},transition:{type:"spring",stiffness:340,damping:30},style:{visibility:a?"visible":"hidden"},children:[n.jsxs("div",{className:"ws-agent-stage",children:[a&&n.jsxs(n.Fragment,{children:[n.jsx("div",{className:"ws-agent-mentions is-left","aria-hidden":!ce.length,children:ce.filter((e,r)=>r%2===0).map(e=>n.jsx(Bt,{mention:e},e.kind+e.name))}),n.jsx("button",{type:"button",className:"ws-agent-figure","aria-label":F?"Stop talking":we?"Stop listening":me?"Talk to Jarvis":"Jarvis",onClick:()=>{var e;if((e=I.current)!=null&&e.busy){le(),me&&ve();return}me&&!w&&ve()},children:n.jsx(zn,{state:Q==="blocked"?"error":m,levelRef:C,density:16e3,className:"absolute inset-0"})}),n.jsx("div",{className:"ws-agent-mentions is-right","aria-hidden":!ce.length,children:ce.filter((e,r)=>r%2===1).map(e=>n.jsx(Bt,{mention:e},e.kind+e.name))}),n.jsx("p",{className:"ws-agent-caption","aria-hidden":"true",children:D?D.words.slice(Math.max(0,D.shown-14),D.shown).map((e,r,s)=>n.jsxs("span",{children:[e," "]},D.shown-s.length+r)):null})]}),n.jsxs("header",{className:"ws-agent-head",children:[n.jsxs("div",{children:[n.jsx("b",{children:"Jarvis"}),n.jsxs("span",{"aria-live":"polite",children:[n.jsx("i",{className:"ws-agent-dot is-"+(Q==="blocked"?"error":m)}),Un[Q]||(Dn[m]??"Working")]})]}),n.jsxs("div",{className:"ws-agent-headbtns",children:[me&&n.jsxs("button",{type:"button",className:"ws-agent-hf",onClick:Ye,"aria-pressed":J,title:J?"Hands-free is on: I keep listening after every reply, even when we change pages. Tap to turn off.":"Turn on hands-free: talk without tapping, across pages.",children:[n.jsx("i",{}),"Hands-free"]}),l&&!J&&n.jsx("button",{type:"button",className:"ws-agent-stop",onClick:()=>{h(!1),le(),ae(!0)},"aria-label":"End the conversation",title:"Hands-free is on: I listen again after each reply. Tap to end.",children:"End"}),F&&n.jsxs("button",{type:"button",className:"ws-agent-stop",onClick:le,"aria-label":"Stop talking",title:"Stop (Esc)",children:[n.jsx(Rt,{size:11,fill:"currentColor"}),"Stop"]}),n.jsx("button",{type:"button",onClick:ue,"aria-pressed":ye,"aria-label":ye?"Stop reading replies aloud":"Read replies aloud",title:ye?"Voice on":"Voice off",children:ye?n.jsx(bn,{size:16}):n.jsx(vn,{size:16})}),n.jsx("button",{type:"button",onClick:()=>i(!1),"aria-label":"Close Jarvis",children:n.jsx(Kt,{size:16})})]})]})]}),n.jsxs("div",{className:"ws-agent-thread",ref:Ze,children:[!H.length&&n.jsxs("div",{className:"ws-agent-hello",children:[n.jsxs("p",{children:[n.jsxs("b",{children:["Hi ",t.userName.split(" ")[0],", I'm Jarvis."]})," ",t.aiReady?`Give me whole jobs: "find my 3 hottest quiet deals, draft follow-ups and set tasks for Friday." I look things up across your CRM, draft emails for you to review, and prepare changes you confirm. I know which page you're on, and I remember your preferences.`:`I can tell you what needs attention, answer questions like "which deals went quiet this week?", summarize a lead's history, draft emails for you to review, and set up changes that you confirm.`]}),!t.aiReady&&n.jsx("p",{className:"ws-agent-note",children:"Briefings, data questions and changes work now. Email drafts and smarter understanding need the AI model turned on in Settings → BlackSync AI."}),me&&n.jsx("p",{className:"ws-agent-note",children:`Tap me once and just talk: I answer, then listen again until you say "that's all", tap End, or go quiet. I stay open as you move around the CRM, and I can open pages for you.`}),n.jsx("p",{className:"ws-agent-note",children:"Nothing is saved until you press Confirm. I never send, delete or spend anything."})]}),H.map(e=>n.jsx("div",{className:"ws-agent-msg is-"+e.from+("type"in e?" is-"+e.type:""),children:e.from==="me"?n.jsx("p",{children:e.text}):n.jsx(Bn,{message:ne&&ne.id===e.id?{...e,text:ne.text}:e,liveText:(ne==null?void 0:ne.id)===e.id,onDraft:r=>re(`Draft a follow-up email to ${r}`),onOpenDraft:Fe,onAddTask:gt,onSkipTask:r=>A(s=>s.map(p=>p.id===r?{...p,done:"skipped"}:p)),onConfirm:mt,onPrompt:r=>re(r),pending:H.filter(r=>r.from==="agent"&&r.type==="action"&&r.group===e.id&&!r.done).length,onConfirmAll:async()=>{var r;for(const s of E.current)s.from==="agent"&&s.type==="action"&&s.group===e.id&&!s.done&&await((r=Qe.current.get(s.id))==null?void 0:r())},register:(r,s)=>{s?Qe.current.set(r,s):Qe.current.delete(r)},onCancel:r=>A(s=>s.map(p=>p.id===r?{...p,done:{ok:!1,message:"Cancelled. Nothing was changed."}}:p))})},e.id)),w&&n.jsxs("div",{className:"ws-agent-msg is-agent is-typing","aria-label":"Working",children:[n.jsx("span",{}),n.jsx("span",{}),n.jsx("span",{})]})]}),n.jsxs("div",{className:"ws-agent-chips",children:[Oe.map(e=>n.jsx("button",{type:"button",onClick:e.act,children:e.label},e.label)),!!H.length&&n.jsx("button",{type:"button",onClick:()=>{var e;(e=He.current)==null||e.abort(),X.current++,le(),L(!1),A([]),g([]),d("idle")},children:"Clear"})]}),n.jsxs("form",{className:"ws-agent-input",onSubmit:e=>{e.preventDefault(),re(R)},children:[n.jsx("textarea",{ref:Ae,rows:1,value:R,maxLength:2e3,placeholder:Q==="listening"?J?"Listening… just talk, I answer when you pause":"Listening… tap ■ when you're done":Q==="transcribing"?"Turning that into text…":"Ask Jarvis, or tell me what to draft…","aria-label":"Message Jarvis",onChange:e=>Ke(e.target.value),onBlur:()=>{!w&&m==="listening"&&d("idle")},onKeyDown:e=>{e.key==="Enter"&&!e.shiftKey&&(e.preventDefault(),re(R))}}),me&&n.jsx("button",{type:"button",className:"ws-agent-mic"+(we?" is-on":"")+(Q==="transcribing"?" is-busy":"")+(Q==="blocked"?" is-blocked":""),onClick:ve,disabled:Q==="transcribing","aria-pressed":we,"aria-label":we?"Stop listening":Q==="blocked"?"Microphone blocked: tap to try again":"Talk to Jarvis",children:we?n.jsx(Rt,{size:14}):Q==="blocked"?n.jsx(yn,{size:16}):n.jsx(xn,{size:16})}),n.jsx("button",{type:"submit",disabled:!R.trim(),"aria-label":"Send to Jarvis",children:n.jsx(fn,{size:16})})]})]})]})}function Bt({mention:t}){const a=t.kind==="deal"?"Deal":t.kind==="task"?"Task":t.kind==="contact"?"Contact":"Lead";return n.jsxs("a",{className:"ws-agent-mention",href:t.url,children:[n.jsx("i",{children:a}),n.jsx("b",{children:t.name}),(t.detail||(t.label!==t.name?t.label.split(" · ").slice(1).join(" · "):""))&&n.jsx("small",{children:t.detail||t.label.split(" · ").slice(1).join(" · ")})]})}function Bn({message:t,liveText:a=!1,onDraft:i,onOpenDraft:l,onAddTask:h,onSkipTask:x,onConfirm:y,onCancel:c,onPrompt:j,pending:R=0,onConfirmAll:b,register:w}){const[L,m]=u.useState(t.type==="draft"?t.draft.subject:""),[d,H]=u.useState(t.type==="draft"?t.draft.body:""),[A,E]=u.useState(!1),[C,D]=u.useState(()=>t.type==="action"?Object.fromEntries(t.proposal.fields.map(g=>[g.name,String(g.value??"")])):{}),[$,F]=u.useState(!1),[V,ne]=u.useState(null),O=u.useRef(C);O.current=C;const Y=u.useRef(!1),ce=u.useCallback(async()=>{t.type!=="action"||t.done||Y.current||t.proposal.fields.some(g=>g.required&&!String(O.current[g.name]??"").trim())||(Y.current=!0,F(!0),ne(null),ne(await y(t,O.current)),Y.current=!1,F(!1))},[t,y]);if(u.useEffect(()=>{if(!(t.type!=="action"||t.done||!w))return w(t.id,ce),()=>w(t.id,null)},[t,w,ce]),t.type==="action"){const g=t.proposal,v=g.fields.filter(T=>T.required&&!String(C[T.name]??"").trim()).map(T=>T.label);return t.done?n.jsxs("div",{className:"ws-agent-task",children:[t.text&&n.jsx("p",{children:t.text}),n.jsxs("div",{className:"ws-agent-taskcard"+(t.done.ok?" is-done":" is-cancelled"),children:[t.done.ok?n.jsx(xt,{size:15}):n.jsx(Kt,{size:15}),n.jsxs("div",{children:[n.jsxs("b",{children:[g.title,g.lead?" · "+g.lead:""]}),n.jsx("small",{children:t.done.message})]})]}),t.done.ok&&t.done.url&&n.jsx("div",{className:"ws-agent-actions",children:n.jsxs("a",{className:"is-link",href:t.done.url,children:["Open",n.jsx(ut,{size:14})]})})]}):n.jsxs("form",{className:"ws-agent-act","data-group":t.group,onSubmit:T=>{T.preventDefault(),ce()},children:[t.text&&n.jsx("p",{children:t.text}),n.jsxs("div",{className:"ws-agent-mail",children:[n.jsxs("div",{children:[n.jsx("span",{children:"Change"}),n.jsx("b",{children:g.title}),g.lead&&(g.lead_url?n.jsx("a",{href:g.lead_url,children:g.lead}):n.jsx("em",{children:g.lead}))]}),g.fields.map(T=>n.jsxs("label",{className:T.type==="textarea"?"is-wide":"",children:[n.jsxs("span",{children:[T.label,T.required?" *":""]}),T.type==="select"?n.jsx("select",{value:C[T.name]??"",onChange:X=>D(P=>({...P,[T.name]:X.target.value})),children:(T.options??[]).map(X=>n.jsx("option",{value:String(X.value),children:X.label},String(X.value)))}):T.type==="textarea"?n.jsx("textarea",{rows:3,value:C[T.name]??"",maxLength:5e3,onChange:X=>D(P=>({...P,[T.name]:X.target.value}))}):n.jsx("input",{type:T.type,inputMode:T.type==="number"?"decimal":void 0,min:T.type==="number"?0:void 0,step:T.type==="number"?"any":void 0,value:C[T.name]??"",maxLength:255,onChange:X=>D(P=>({...P,[T.name]:X.target.value}))})]},T.name))]}),V&&n.jsx("p",{className:"ws-agent-problem",role:"alert",children:V}),n.jsxs("div",{className:"ws-agent-actions",children:[n.jsx("button",{type:"submit",className:"is-primary",disabled:$||!!v.length,title:v.length?"Fill in: "+v.join(", "):void 0,children:$?"Saving…":"Confirm"}),n.jsx("button",{type:"button",onClick:()=>c(t.id),disabled:$,children:"Cancel"})]})]})}if(t.type==="brief")return n.jsxs("div",{className:"ws-agent-brief",children:[t.text&&n.jsx("p",{children:t.text}),t.sections.map(g=>n.jsxs("section",{children:[n.jsxs("h4",{children:[g.title," ",n.jsx("small",{children:g.items.length})]}),n.jsx("ul",{children:g.items.map((v,T)=>n.jsxs("li",{className:v.url?"":"is-plain",children:[v.url&&(!v.external||/^https?:\/\//i.test(v.url))?n.jsxs("a",{href:v.url,...v.external?{target:"_blank",rel:"noopener noreferrer nofollow"}:{},children:[n.jsx("b",{children:v.title}),n.jsx("small",{children:v.detail})]}):n.jsxs("div",{children:[n.jsx("b",{children:v.title}),n.jsx("small",{children:v.detail})]}),v.prompt?n.jsx("button",{type:"button",className:"ws-agent-do",onClick:()=>j(v.prompt),children:v.prompt_label||"Handle it"}):v.lead_id&&n.jsx("button",{type:"button",onClick:()=>i(v.title),title:"Draft a follow-up email",children:n.jsx(mn,{size:13})}),v.url&&n.jsx(ut,{size:13,"aria-hidden":"true"})]},T))}),g.actions&&g.actions.length>0&&n.jsx("div",{className:"ws-agent-oneTap",children:g.actions.map(v=>n.jsx("button",{type:"button",onClick:()=>j(v.prompt),children:v.label},v.label))})]},g.key))]});if(t.type==="draft"){const g=t.draft;return n.jsxs("div",{className:"ws-agent-draft",children:[t.text&&n.jsx("p",{children:t.text}),g.review_url&&n.jsx("p",{className:"ws-agent-note",children:"Saved to Jarvis drafts in your inbox. Nothing sends until you approve it."}),n.jsxs("div",{className:"ws-agent-mail",children:[n.jsxs("div",{children:[n.jsx("span",{children:"To"}),g.to?n.jsx("b",{children:g.to_name?`${g.to_name} <${g.to}>`:g.to}):n.jsxs("em",{children:["No email on file for ",g.lead]})]}),n.jsxs("label",{children:[n.jsx("span",{children:"Subject"}),n.jsx("input",{value:L,onChange:v=>m(v.target.value),maxLength:255})]}),n.jsx("textarea",{value:d,onChange:v=>H(v.target.value),rows:8,"aria-label":"Email body"})]}),n.jsxs("div",{className:"ws-agent-actions",children:[g.review_url&&L===g.subject&&d===g.body?n.jsxs("a",{className:"is-primary",href:g.review_url,children:["Review & send",n.jsx(ut,{size:14})]}):n.jsxs("button",{type:"button",className:"is-primary",onClick:()=>l({...g,subject:L,body:d}),children:["Review & send from lead",n.jsx(ut,{size:14})]}),n.jsxs("button",{type:"button",onClick:()=>{var v;(v=navigator.clipboard)==null||v.writeText(`Subject: ${L}

${d}`),E(!0),setTimeout(()=>E(!1),1600)},children:[A?n.jsx(xt,{size:14}):n.jsx(gn,{size:14}),A?"Copied":"Copy"]})]})]})}if(t.type==="task"){const g=t.task;return n.jsxs("div",{className:"ws-agent-task",children:[t.text&&n.jsx("p",{children:t.text}),n.jsxs("div",{className:"ws-agent-taskcard",children:[n.jsx(wn,{size:15}),n.jsxs("div",{children:[n.jsx("b",{children:g.title}),n.jsx("small",{children:[g.due?"Due "+new Date(g.due+"T12:00:00").toLocaleDateString(void 0,{weekday:"short",month:"short",day:"numeric"}):"No due date",g.lead].filter(Boolean).join(" · ")})]})]}),t.done?n.jsx("p",{className:"ws-agent-note",children:t.done==="added"?"Added to your tasks.":"Skipped."}):n.jsxs("div",{className:"ws-agent-actions",children:[n.jsx("button",{type:"button",className:"is-primary",onClick:()=>h(t),children:"Add task"}),n.jsx("button",{type:"button",onClick:()=>x(t.id),children:"Not now"})]})]})}return n.jsxs("div",{className:"ws-agent-answer",children:[t.type==="answer"&&t.steps&&t.steps.length>0&&n.jsxs("details",{className:"ws-agent-steps",children:[n.jsx("summary",{children:t.steps.length===1?t.steps[0]:`Did ${t.steps.length} things`}),n.jsx("ul",{children:t.steps.map((g,v)=>n.jsx("li",{children:g},v))})]}),a&&!t.text?n.jsxs("p",{className:"ws-agent-dots","aria-label":"Jarvis is talking",children:[n.jsx("span",{}),n.jsx("span",{}),n.jsx("span",{})]}):n.jsx("p",{className:a?"is-live":void 0,children:t.text}),R>1&&b&&n.jsxs("div",{className:"ws-agent-actions",children:[n.jsxs("button",{type:"button",className:"is-primary",onClick:b,children:[n.jsx(xt,{size:14}),"Confirm all ",R]}),n.jsx("small",{className:"ws-agent-note",children:"Or check and confirm each card below."})]})]})}const Wt=document.getElementById("ws-agent"),Yt=document.getElementById("ws-agent-config");Wt&&Yt&&un.createRoot(Wt).render(n.jsx(qn,{config:JSON.parse(Yt.textContent||"{}")}));
